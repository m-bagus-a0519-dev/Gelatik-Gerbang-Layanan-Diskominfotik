<?php

namespace Tests\Feature\Workflow;

use App\Workflow\CardValueRules;
use PHPUnit\Framework\TestCase;

/** Aturan nilai kartu per jenis, diuji langsung tanpa basis data. */
class CardValueRulesTest extends TestCase
{
    private const OPSI = ['Domain', 'Data', 'Aplikasi'];

    private function komponen(string $type, array $extra = [], bool $wajib = false): array
    {
        return ['key' => 'k', 'label' => 'Isian', 'type' => $type, 'required' => $wajib] + $extra;
    }

    public function test_pilih_satu_harus_salah_satu_opsi(): void
    {
        $c = $this->komponen('choice', ['options' => self::OPSI]);
        $this->assertNull(CardValueRules::error($c, 'Data'));
        $this->assertSame('Pilihan untuk Isian tidak dikenal.', CardValueRules::error($c, 'Hosting'));
    }

    public function test_pilih_beberapa_dinormalisasi_tanpa_duplikat_dan_harus_dari_opsi(): void
    {
        $c = $this->komponen('multi', ['options' => self::OPSI]);
        $v = CardValueRules::normalize($c, ['Data', 'Domain', 'Data', '']);
        $this->assertSame(['Data', 'Domain'], $v);
        $this->assertNull(CardValueRules::error($c, $v));
        $this->assertSame('Pilihan untuk Isian tidak dikenal.', CardValueRules::error($c, ['Data', 'Hosting']));
    }

    public function test_tanggal_harus_valid(): void
    {
        $c = $this->komponen('date');
        $this->assertNull(CardValueRules::error($c, '2026-12-15'));
        $this->assertSame('Isian harus berupa tanggal yang valid.', CardValueRules::error($c, '2026-02-30'));
        $this->assertSame('Isian harus berupa tanggal yang valid.', CardValueRules::error($c, '15/12/2026'));
    }

    public function test_angka_patuh_min_dan_max(): void
    {
        $c = $this->komponen('number', ['min' => 1, 'max' => 10]);
        $this->assertSame(3, CardValueRules::normalize($c, '3'));
        $this->assertNull(CardValueRules::error($c, 1));
        $this->assertNull(CardValueRules::error($c, 10));
        $this->assertSame('Isian minimal 1.', CardValueRules::error($c, 0));
        $this->assertSame('Isian maksimal 10.', CardValueRules::error($c, 11));
        $this->assertSame('Isian harus berupa angka.', CardValueRules::error($c, 'banyak'));
    }

    public function test_url_hanya_http_atau_https_dan_maks_2000_karakter(): void
    {
        $c = $this->komponen('url');
        $this->assertNull(CardValueRules::error($c, 'https://contoh.go.id/dokumen'));
        $this->assertNull(CardValueRules::error($c, 'http://contoh.go.id'));
        $this->assertNotNull(CardValueRules::error($c, 'javascript:alert(1)'));
        $this->assertNotNull(CardValueRules::error($c, 'contoh.go.id'));
        $this->assertNotNull(CardValueRules::error($c, 'https://'.str_repeat('a', 2000).'.id'));
    }

    public function test_jam_disimpan_seragam_dan_tulisan_bebas_ditolak(): void
    {
        $c = $this->komponen('time');
        foreach (['09:00' => '09:00', '9.30' => '09:30', ' 23:59:00 ' => '23:59'] as $raw => $jadi) {
            $this->assertSame($jadi, CardValueRules::normalize($c, $raw));
            $this->assertNull(CardValueRules::error($c, $jadi));
        }
        foreach (['pagi jam 9', '24:00', '12:60', '9', '09:00-10:00'] as $raw) {
            $this->assertSame('Isian harus berupa jam, misalnya 09:00.', CardValueRules::error($c, CardValueRules::normalize($c, $raw)), $raw);
        }
        $this->assertNull(CardValueRules::normalize($c, ['09:00']));
    }

    public function test_email_harus_alamat_yang_sah(): void
    {
        $c = $this->komponen('email');
        $this->assertSame('budi@contoh.go.id', CardValueRules::normalize($c, ' budi@contoh.go.id '));
        $this->assertNull(CardValueRules::error($c, 'budi@contoh.go.id'));
        foreach (['budi', 'budi@', 'budi contoh.go.id', 'a@b.id, c@d.id'] as $raw) {
            $this->assertSame('Isian harus berupa alamat email, misalnya nama@contoh.go.id.', CardValueRules::error($c, $raw), $raw);
        }
    }

    public function test_kosong_hanya_ditolak_bila_wajib(): void
    {
        foreach (['choice', 'multi', 'date', 'time', 'number', 'url', 'email', 'text'] as $type) {
            $this->assertNull(CardValueRules::error($this->komponen($type, ['options' => self::OPSI]), null), $type);
            $this->assertNotNull(CardValueRules::error($this->komponen($type, ['options' => self::OPSI], wajib: true), null), $type);
        }
        $this->assertSame('Isian wajib dipilih minimal satu.', CardValueRules::error($this->komponen('multi', ['options' => self::OPSI], wajib: true), []));
    }

    public function test_angka_nol_tetap_jawaban_dan_ya_tidak_dinormalisasi(): void
    {
        $this->assertNull(CardValueRules::error($this->komponen('number', ['min' => 0], wajib: true), 0));
        $this->assertSame(0, CardValueRules::normalize($this->komponen('number'), '0'));
        $this->assertTrue(CardValueRules::normalize($this->komponen('toggle'), '1'));
        $this->assertFalse(CardValueRules::normalize($this->komponen('toggle'), '0'));
    }
}

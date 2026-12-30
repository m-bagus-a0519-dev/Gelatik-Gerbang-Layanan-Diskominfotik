<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Jawaban kartu di tengah proses (respondCard) per jenis komponen: nilai sah disimpan dalam bentuk ternormalisasi,
 * nilai di luar aturan ditolak dan kartu tetap terbuka.
 */
class CardResponseTypesTest extends WorkflowTestCase
{
    /** Kartu perbaikan terbuka yang komponennya diganti dengan $komponen. */
    private function kartu(array $komponen): CardInstance
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'perbaiki');
        $ci = CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->firstOrFail();
        $ci->update(['components' => $komponen]);

        return $ci->fresh();
    }

    private function semua(): array
    {
        return [
            ['key' => 'pilih', 'type' => 'choice', 'label' => 'Kategori', 'required' => true, 'options' => ['Strategis', 'Tinggi']],
            ['key' => 'layanan', 'type' => 'multi', 'label' => 'Layanan', 'required' => true, 'options' => ['Domain', 'Data', 'Aplikasi']],
            ['key' => 'tanggal', 'type' => 'date', 'label' => 'Tanggal', 'required' => true],
            ['key' => 'jumlah', 'type' => 'number', 'label' => 'Jumlah', 'required' => true, 'min' => 1, 'max' => 100, 'unit' => 'orang'],
            ['key' => 'tautan', 'type' => 'url', 'label' => 'Tautan', 'required' => false],
            ['key' => 'jam', 'type' => 'time', 'label' => 'Jam mulai', 'required' => false],
            ['key' => 'surel', 'type' => 'email', 'label' => 'Email', 'required' => false],
        ];
    }

    public function test_nilai_sah_semua_jenis_disimpan_dalam_bentuk_ternormalisasi(): void
    {
        $ci = $this->kartu($this->semua());
        $u = $this->as('opd.bkd@spbe.test');

        $this->e->respondCard($ci, [
            'pilih' => 'Tinggi',
            'layanan' => ['Data', 'Domain', 'Data'],
            'tanggal' => '2026-12-15',
            'jumlah' => '7',
            'tautan' => 'https://contoh.go.id/dokumen',
            'jam' => '9.00',
            'surel' => 'budi@contoh.go.id',
        ], [], $u);

        $this->assertSame([
            'pilih' => 'Tinggi',
            'layanan' => ['Data', 'Domain'],
            'tanggal' => '2026-12-15',
            'jumlah' => 7,
            'tautan' => 'https://contoh.go.id/dokumen',
            'jam' => '09:00',
            'surel' => 'budi@contoh.go.id',
        ], $ci->fresh()->responses);
        $this->assertSame('responded', $ci->fresh()->status);
    }

    public static function nilaiTidakSah(): array
    {
        return [
            'pilihan di luar opsi' => [['pilih' => 'Rendah'], 'pilih'],
            'pilih beberapa di luar opsi' => [['layanan' => ['Domain', 'Hosting']], 'layanan'],
            'tanggal tidak valid' => [['tanggal' => '2026-02-30'], 'tanggal'],
            'angka di atas maksimum' => [['jumlah' => 101], 'jumlah'],
            'angka di bawah minimum' => [['jumlah' => 0], 'jumlah'],
            'bukan angka' => [['jumlah' => 'banyak'], 'jumlah'],
            'jam ditulis bebas' => [['jam' => 'pagi jam 9'], 'jam'],
            'email tanpa domain' => [['surel' => 'budi'], 'surel'],
            'tautan tanpa http' => [['tautan' => 'contoh.go.id'], 'tautan'],
            'tautan skema berbahaya' => [['tautan' => 'javascript:alert(1)'], 'tautan'],
        ];
    }

    #[DataProvider('nilaiTidakSah')]
    public function test_nilai_di_luar_aturan_ditolak_dan_kartu_tetap_terbuka(array $salah, string $kunci): void
    {
        $ci = $this->kartu($this->semua());
        $u = $this->as('opd.bkd@spbe.test');
        $sah = ['pilih' => 'Strategis', 'layanan' => ['Domain'], 'tanggal' => '2026-12-15', 'jumlah' => 3];

        try {
            $this->e->respondCard($ci, array_merge($sah, $salah), [], $u);
            $this->fail("Seharusnya ditolak: {$kunci}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey("values.{$kunci}", $e->errors());
        }
        $this->assertSame('open', $ci->fresh()->status);
    }

    public function test_pilih_beberapa_wajib_minimal_satu(): void
    {
        $ci = $this->kartu($this->semua());
        $u = $this->as('opd.bkd@spbe.test');

        $this->expectException(ValidationException::class);
        $this->e->respondCard($ci, ['pilih' => 'Strategis', 'layanan' => [], 'tanggal' => '2026-12-15', 'jumlah' => 3], [], $u);
    }
}

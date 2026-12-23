<?php

namespace Tests\Feature\Workflow;

use App\Models\Card;
use App\Models\CardInstance;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Pengajuan OPD (jalur formulir) memeriksa isian kartu pengajuan sesuai jenisnya, sama seperti jalur respons. */
class SubmitCardValueTest extends WorkflowTestCase
{
    private function kirim(array $cards): TestResponse
    {
        return $this->actingAs(User::where('email', 'opd.bkd@spbe.test')->firstOrFail())
            ->post('/layanan/INS/ajukan', ['title' => 'Uji insiden', 'items' => [], 'cards' => $cards]);
    }

    private function isianSah(int $id): array
    {
        return [$id => [
            'jenis' => 'Defacement', 'kronologi' => 'Tampilan situs berubah.', 'tanggal' => '2026-12-10',
            'sistem' => ['Portal SPBE'], 'jumlah' => 5, 'laporan_awal' => 'https://contoh.go.id/laporan',
        ]];
    }

    private function kartuLaporan(): int
    {
        return Card::where('title', 'Laporan insiden')->firstOrFail()->id;
    }

    public function test_pengajuan_sah_menyimpan_nilai_ternormalisasi(): void
    {
        $id = $this->kartuLaporan();
        $sebelum = ServiceRequest::count();

        $this->kirim($this->isianSah($id))->assertSessionHasNoErrors();

        $this->assertSame($sebelum + 1, ServiceRequest::count());
        $ci = CardInstance::where('title', 'Laporan insiden')->latest('id')->firstOrFail();
        $this->assertSame(5, $ci->responses['jumlah']);
        $this->assertSame(['Portal SPBE'], $ci->responses['sistem']);
        $this->assertSame('2026-12-10', $ci->responses['tanggal']);
    }

    /** @return array<string, array{0: string, 1: mixed}> */
    public static function isianTidakSah(): array
    {
        return [
            'angka di atas maksimum' => ['jumlah', 5000],
            'tautan tanpa http' => ['laporan_awal', 'contoh.go.id'],
            'pilih beberapa di luar opsi' => ['sistem', ['Hosting']],
            'tanggal tidak valid' => ['tanggal', '2026-02-30'],
        ];
    }

    #[DataProvider('isianTidakSah')]
    public function test_isian_di_luar_aturan_ditolak_dan_tidak_membuat_permohonan(string $kunci, mixed $salah): void
    {
        $id = $this->kartuLaporan();
        $isian = $this->isianSah($id);
        $isian[$id][$kunci] = $salah;
        $sebelum = ServiceRequest::count();

        $this->kirim($isian)->assertSessionHasErrors(["cards.{$id}.{$kunci}"]);

        $this->assertSame($sebelum, ServiceRequest::count());
    }
}

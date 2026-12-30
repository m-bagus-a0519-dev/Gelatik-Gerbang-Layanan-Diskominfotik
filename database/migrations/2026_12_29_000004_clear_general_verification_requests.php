<?php

use App\Workflow\TeamTaskRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Daftar permintaan umum tugas "Verifikasi berkas" dikosongkan (docs/28 N4): yang diperiksa Tim Verifikasi dipilih per layanan.
 * Hanya bila isinya masih salinan otomatis; tulisan yang sudah diubah tim dibiarkan. Daftar asalnya tetap ada di kolom `needs`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->swap(fn (?string $now, ?string $copied) => $now === $copied, fn () => null);
    }

    public function down(): void
    {
        $this->swap(fn (?string $now) => $now === null, fn (?string $copied) => $copied);
    }

    private function swap(Closure $when, Closure $to): void
    {
        foreach (DB::table('packages')->where('code', 'ver-berkas')->whereNotNull('needs')->get(['id', 'needs', 'request_detail']) as $p) {
            $copied = TeamTaskRules::textsFrom(json_decode($p->needs, true) ?: [])['request_detail'];
            if ($copied !== null && $when($p->request_detail, $copied)) {
                DB::table('packages')->where('id', $p->id)->update(['request_detail' => $to($copied)]);
            }
        }
    }
};

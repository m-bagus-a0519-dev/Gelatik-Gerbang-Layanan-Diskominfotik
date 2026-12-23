<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** OPD tidak menerima petunjuk internal di data halaman, termasuk yang tidak tampil di layar (evaluasi docs/24 S3). */
class OpdDataLeakTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function beforeRefreshingDatabase(): void
    {
        Storage::fake();
    }

    /** Semua nama petugas dinas tidak boleh muncul di halaman permohonan, beranda, pemberitahuan, maupun ekspor OPD. */
    public function test_nama_petugas_tidak_terkirim_ke_opd(): void
    {
        $this->withoutVite();
        $officers = User::where('role', '!=', 'opd')->pluck('name');
        $r = ServiceRequest::where('title', 'Aplikasi Rujukan Pasien Terpadu')->firstOrFail();
        $officer = User::where('email', 'infra@spbe.test')->firstOrFail();
        $boss = User::where('email', 'superadmin@spbe.test')->firstOrFail();
        // Semua bentuk kalimat riwayat yang memuat nama.
        $this->actingAs($officer);
        foreach ([
            ['stage_started', "{$officer->name} (Sub Tim A (Uji)) mulai mengerjakan \"X\"."],
            ['card_closed', "Kartu \"X\" ditutup oleh superadmin {$boss->name} untuk Tim A tanpa jawaban OPD. Alasan: sudah jelas"],
            ['stage_done', "Tim A menyelesaikan \"X\", diselesaikan oleh {$officer->name} (ditunjuk: {$officer->name}, {$boss->name})."],
            ['part_done', "Bagian \"X\" (Tim A) selesai pada \"Y\", diselesaikan oleh {$officer->name} (ditunjuk: {$boss->name})."],
        ] as [$action, $text]) {
            Activity::log($r, $action, $text);
        }
        Activity::$onBehalf = "oleh superadmin {$boss->name} untuk Tim A";
        Activity::log($r, 'message', 'Tim A mengirim pesan teknis ke OPD.');
        Activity::$onBehalf = null;

        $opd = User::where('email', 'opd.dinkes@spbe.test')->firstOrFail();
        $urls = ServiceRequest::where('opd_id', $opd->opd_id)->pluck('id')->map(fn ($id) => "/permohonan/{$id}")->concat(['/beranda', '/permohonan', '/pemberitahuan', '/notifikasi']);
        foreach ($urls as $url) {
            $props = $this->actingAs($opd)->get($url)->assertOk()->viewData('page')['props'];
            // Pengalih akun demo (hanya lokal) memang memuat nama akun contoh.
            $json = json_encode(\Illuminate\Support\Arr::except($props, ['demo_accounts', 'auth.demo_accounts', 'app.demo_accounts']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ($officers as $name) {
                $this->assertStringNotContainsString($name, $json, "{$name} terlihat di {$url}");
            }
        }

        $seen = collect($this->get("/permohonan/{$r->id}")->viewData('page')['props']['activities'])->pluck('description');
        $this->assertContains('Sub Tim A (Uji) mulai mengerjakan "X".', $seen);
        $this->assertContains('Kartu "X" ditutup oleh tim tanpa jawaban OPD. Alasan: sudah jelas', $seen);
        $this->assertContains('Tim A menyelesaikan "X".', $seen);
        $this->assertContains('Bagian "X" (Tim A) selesai pada "Y".', $seen);
        $this->assertContains('Tim A mengirim pesan teknis ke OPD.', $seen);
        $this->assertTrue($seen->contains(fn ($d) => str_contains($d, $opd->name)), 'Nama pemohon tetap tampil.');

        $path = \App\Support\RequestExport::build($r->fresh(), $opd);
        $zip = new \ZipArchive;
        $zip->open($path);
        $html = html_entity_decode($zip->getFromName('ringkasan.html'));
        $zip->close();
        unlink($path);
        foreach ($officers as $name) {
            $this->assertStringNotContainsString($name, $html);
        }

        // Internal tetap melihat nama.
        $internal = json_encode($this->actingAs(User::where('email', 'verifikasi@spbe.test')->first())->get("/permohonan/{$r->id}")->viewData('page')['props']['activities']);
        $this->assertStringContainsString($officer->name, $internal);
    }

    private function definitionSeenBy(string $email, ServiceRequest $r): array
    {
        $this->withoutVite();

        return $this->actingAs(User::where('email', $email)->firstOrFail())->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props']['definition'];
    }

    public function test_definisi_untuk_opd_tanpa_petunjuk_verifikasi_dan_tim_penerima(): void
    {
        $r = ServiceRequest::where('title', 'Aplikasi Rujukan Pasien Terpadu')->firstOrFail();
        $v = $r->version;
        $def = $v->definition;
        $def['phases'][0]['verify'] = true;
        $def['phases'][0]['service_cards'][0]['components'][0] += ['verify' => true, 'verify_hint' => 'Cocokkan tanda tangan', 'recipients' => ['KIUF']];
        $v->update(['definition' => $def]);

        $opd = $this->definitionSeenBy('opd.dinkes@spbe.test', $r);
        $json = json_encode($opd);
        $this->assertStringNotContainsString('verify_hint', $json);
        $this->assertStringNotContainsString('recipients', $json);
        $this->assertArrayNotHasKey('verify', $opd['phases'][0]['service_cards'][0]['components'][0]);
        // Struktur yang dipakai diagram tetap ada.
        $this->assertTrue($opd['phases'][0]['verify']);
        $this->assertSame(array_column($def['phases'], 'key'), array_column($opd['phases'], 'key'));

        $this->assertStringContainsString('verify_hint', json_encode($this->definitionSeenBy('verifikasi@spbe.test', $r)));
    }
}

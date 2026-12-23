<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Attachment;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Ekspor satu paket: isi sesuai hak pengunduh, lampiran ikut, OPD tidak mendapat catatan internal. */
class RequestExportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function beforeRefreshingDatabase(): void
    {
        Storage::fake();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function u(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** Unduh ZIP lalu kembalikan [daftar nama berkas, isi ringkasan.html]. */
    private function export(string $email, ServiceRequest $r): array
    {
        $res = $this->actingAs($this->u($email))->get("/permohonan/{$r->id}/ekspor");
        $res->assertOk()->assertHeader('Content-Type', 'application/zip');
        $path = $res->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $html = $zip->getFromName('ringkasan.html');
        $zip->close();

        return [$names, $html];
    }

    private function requestWithAttachment(): ServiceRequest
    {
        $att = Attachment::whereNotNull('path')->firstOrFail();
        Storage::put($att->path, 'isi contoh');

        return ServiceRequest::findOrFail($att->service_request_id);
    }

    public function test_opd_mendapat_salinan_opd_tanpa_catatan_internal(): void
    {
        $r = $this->requestWithAttachment();
        Activity::create(['service_request_id' => $r->id, 'action' => 'x', 'description' => 'RAHASIA-INTERNAL-123', 'internal' => true]);
        $opd = User::where('opd_id', $r->opd_id)->where('role', 'opd')->firstOrFail();

        [$names, $html] = $this->export($opd->email, $r);
        $this->assertContains('ringkasan.html', $names);
        $this->assertNotEmpty(array_filter($names, fn ($n) => str_starts_with($n, 'lampiran/')));
        $this->assertStringContainsString('Salinan untuk OPD', $html);
        $this->assertStringContainsString($r->ticket_no, $html);
        $this->assertStringNotContainsString('RAHASIA-INTERNAL-123', $html);
        $this->assertStringNotContainsString('Pertanyaan internal', $html);
    }

    public function test_tim_mendapat_salinan_internal_dan_unduhan_tercatat(): void
    {
        $r = $this->requestWithAttachment();
        Activity::create(['service_request_id' => $r->id, 'action' => 'x', 'description' => 'RAHASIA-INTERNAL-123', 'internal' => true]);

        [, $html] = $this->export('pimpinan@spbe.test', $r);
        $this->assertStringContainsString('Salinan internal', $html);
        $this->assertStringContainsString('RAHASIA-INTERNAL-123', $html);
        $this->assertTrue(Activity::where('service_request_id', $r->id)->where('action', 'export')->exists());
    }

    public function test_opd_lain_dan_tim_tak_terlibat_ditolak(): void
    {
        $r = $this->requestWithAttachment();
        $other = User::where('role', 'opd')->where('opd_id', '!=', $r->opd_id)->firstOrFail();
        $this->actingAs($other)->get("/permohonan/{$r->id}/ekspor")->assertForbidden();

        $teams = $r->stages()->pluck('team_id')->all();
        $outsider = User::where('role', 'pegawai')->get()->first(fn ($u) => ! $u->isVerifier() && ! \App\Support\Access::canView($u, $r));
        $this->assertNotNull($outsider, 'Butuh admin tim yang tidak terlibat di permohonan contoh.');
        $this->actingAs($outsider)->get("/permohonan/{$r->id}/ekspor")->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Workflow;

use App\Integration\Intakes;
use App\Models\Activity;
use App\Models\ApiKey;
use App\Models\Intake;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Bundle\ServiceBundle;
use App\Support\ServiceTemplates;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

/** docs/28 R1a: layanan dihapus ke "Layanan terhapus", bisa dipulihkan, dan permohonannya tetap berjalan. */
class HapusLayananTest extends WorkflowTestCase
{
    private function svc(string $code = 'SUB'): Service
    {
        return Service::withTrashed()->where('code', $code)->firstOrFail();
    }

    private function hapus(Service $s): void
    {
        $this->as('adminweb@spbe.test');
        $this->delete("/penyusun/{$s->id}")->assertRedirect('/penyusun')->assertSessionHas('success');
    }

    private function titipan(Service $s, array $with = []): Intake
    {
        $opd = User::where('email', 'opd.bkd@spbe.test')->value('opd_id');
        $key = ApiKey::firstOrCreate(['key_hash' => 'uji'], ['module' => 'layanan', 'name' => 'Bot uji', 'prefix' => 'uji', 'level' => 3]);

        return Intake::create($with + ['ticket_no' => 'TB-UJI-1', 'api_key_id' => $key->id, 'service_id' => $s->id, 'opd_id' => $opd, 'external_ref' => 'uji-1',
            'contact_ref' => 'wa:1', 'name' => 'Yusuf', 'email' => 'y@contoh.go.id', 'status' => 'baru', 'responses' => []])->fresh();
    }

    public function test_dihapus_lalu_dipulihkan_dalam_keadaan_tersembunyi(): void
    {
        $s = $this->svc();
        $this->hapus($s);
        $this->assertSoftDeleted($s);
        $this->get('/penyusun')->assertInertia(fn (Assert $p) => $p->where('deleted.0.id', $s->id)
            ->where('services', fn ($rows) => ! collect($rows)->contains('id', $s->id)));
        $this->as('opd.bkd@spbe.test');
        $this->get('/layanan')->assertInertia(fn (Assert $p) => $p->where('services', fn ($rows) => ! collect($rows)->contains('code', 'SUB')));

        $this->as('superadmin@spbe.test');
        $this->post("/penyusun/{$s->id}/pulihkan")->assertRedirect('/penyusun')->assertSessionHas('success');
        $this->assertFalse($s->fresh()->trashed());
        $this->assertFalse($s->fresh()->is_active);
        $this->post("/penyusun/{$s->id}/pulihkan")->assertStatus(422);
        $this->assertSame(1, Activity::where('action', 'service_deleted')->count());
        $this->assertSame(1, Activity::where('action', 'service_restored')->count());
    }

    public function test_layanan_yang_belum_pernah_terbit_juga_bisa_dihapus(): void
    {
        $this->as('superadmin@spbe.test');
        $this->post('/penyusun', ['name' => 'Salah buat'])->assertRedirect();
        $s = Service::where('name', 'Salah buat')->firstOrFail();
        $v = $s->versions()->first();
        $this->delete("/penyusun/{$s->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($s);
        $this->get("/penyusun/{$s->id}/versi/{$v->id}")->assertNotFound();
        $this->delete("/penyusun/{$s->id}")->assertNotFound();
        $this->post("/penyusun/{$s->id}/pulihkan")->assertSessionHas('success');
        $this->get("/penyusun/{$s->id}/versi/{$v->id}")->assertOk();
    }

    public function test_tanpa_kewenangan_ditolak(): void
    {
        $s = $this->svc();
        foreach (['opd.bkd', 'verifikasi', 'pimpinan', 'infra'] as $who) {
            $this->as("{$who}@spbe.test");
            $this->delete("/penyusun/{$s->id}")->assertForbidden();
        }
        $this->assertFalse($s->fresh()->trashed());
        $this->hapus($s);
        $this->as('verifikasi@spbe.test');
        $this->post("/penyusun/{$s->id}/pulihkan")->assertForbidden();
        $this->assertTrue($s->fresh()->trashed());
    }

    public function test_permohonan_berjalan_tetap_bisa_diselesaikan(): void
    {
        $r = $this->submit('SUB');
        $s = $this->svc();
        $this->as('adminweb@spbe.test');
        $running = ServiceRequest::where('service_id', $s->id)->whereNotIn('status', [...ServiceRequest::CLOSED, 'draft'])->count();
        $this->get('/penyusun')->assertInertia(fn (Assert $p) => $p->where('services', fn ($rows) => collect($rows)->firstWhere('id', $s->id)['running_count'] === $running));
        $this->hapus($s);

        $this->get('/permohonan')->assertOk()->assertInertia(fn (Assert $p) => $p->where('services', fn ($rows) => collect($rows)->contains('name', $s->name.' (terhapus)')));
        $this->selesaikan($r);
        $this->assertSame('selesai', $r->fresh()->status);
        $this->as('opd.bkd@spbe.test');
        $this->get("/permohonan/{$r->id}")->assertOk()->assertSee($s->name);
        $this->get('/beranda')->assertOk();
    }

    public function test_pengajuan_baru_ditolak_dengan_penjelasan(): void
    {
        $this->hapus($this->svc());
        $before = ServiceRequest::count();
        $this->as('opd.bkd@spbe.test');
        $this->get('/layanan/SUB/ajukan')->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('Error')->where('message', fn ($m) => str_contains($m, 'sudah tidak dibuka')));
        // Formulir sudah terbuka saat layanan dihapus.
        $this->from('/layanan/SUB/ajukan')->post('/layanan/SUB/ajukan', ['title' => 'Uji'])->assertRedirect()
            ->assertSessionHasErrors(['title' => $this->svc()->closedMessage()]);
        $this->assertSame($before, ServiceRequest::count());
    }

    public function test_titipan_layanan_terhapus_tidak_bisa_dilanjutkan(): void
    {
        $s = $this->svc('PSE');
        $u = User::where('email', 'opd.bkd@spbe.test')->firstOrFail();
        $new = $this->titipan($s);
        $this->titipan($s, ['ticket_no' => 'TB-UJI-2', 'external_ref' => 'uji-2', 'status' => 'dilanjutkan', 'user_id' => $u->id]);
        $this->assertCount(1, Intakes::waitingFor($u));
        $this->as('adminweb@spbe.test');
        $this->get('/penyusun')->assertInertia(fn (Assert $p) => $p->where('services', fn ($rows) => collect($rows)->firstWhere('id', $s->id)['waiting_intakes'] === 2));
        $this->hapus($s);

        $this->assertSame([], Intakes::waitingFor($u));
        $this->as('verifikasi@spbe.test');
        $this->get("/titipan?id={$new->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('picked.service', $s->name.' (terhapus)')
            ->where('picked.service_closed', fn ($m) => str_contains($m, 'sudah tidak dibuka')));
        $this->post("/titipan/{$new->id}/tautkan", ['user_id' => $u->id])->assertSessionHasErrors('user_id');
        $this->assertSame('baru', $new->fresh()->status);
    }

    public function test_kode_layanan_terhapus_tidak_dipakai_ulang(): void
    {
        $this->as('adminweb@spbe.test');
        $this->post('/penyusun', ['name' => 'Layanan kode kembar']);
        $first = Service::where('name', 'Layanan kode kembar')->firstOrFail();
        $path = ServiceBundle::build([$first->id]);
        $this->delete("/penyusun/{$first->id}");
        $this->post('/penyusun', ['name' => 'Layanan kode kembar'])->assertRedirect();
        $this->assertNotSame($first->code, Service::where('name', 'Layanan kode kembar')->firstOrFail()->code);

        $file = fn () => new UploadedFile($path, 'layanan.zip', 'application/zip', null, true);
        $this->post('/penyusun/bundel/periksa', ['file' => $file()])->assertOk()->assertJsonPath('services.0.deleted', true);
        $this->post('/penyusun/bundel', ['file' => $file(), 'services' => [$first->code]])->assertSessionHasErrors('file');
        $this->assertTrue($first->fresh()->trashed());
        unlink($path);
    }

    /** Kerjakan semua tahap sampai permohonan selesai. */
    private function selesaikan(ServiceRequest $r): void
    {
        $this->as('superadmin@spbe.test');
        for ($i = 0; $i < 30 && ! $r->fresh()->isClosed(); $i++) {
            foreach ($r->stages()->whereIn('status', ['ready', 'in_progress'])->get() as $s) {
                match (true) {
                    $s->type === 'verification' => $this->e->verify($s, [], null),
                    $s->type === 'consolidation' => $this->e->consolidate($s, 'Hasil', null, 'https://contoh.go.id/hasil', null),
                    $s->status === 'ready' => $this->e->accept($s),
                    default => $this->e->complete($s, null, 'berhasil', null, $this->outputs($s->stage_key)),
                };
            }
        }
    }
}

<?php

namespace Tests\Feature\Workflow;

use App\Http\Controllers\ServiceBuilderController;
use App\Models\Activity;
use App\Models\CardInstance;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Models\Team;
use App\Models\User;
use App\Support\Uploads;
use App\Workflow\DefinitionValidator;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/** Regresi untuk temuan uji 14 Des yang diperbaiki segera: S-2, B-1, C-1, C-2, S-5, S-1. */
class PerbaikanSegeraTest extends WorkflowTestCase
{
    /** Permohonan PSE yang tahap registrasinya sudah dimulai dan menunggu kartu "Data PSE" dari OPD. */
    private function pseWaitingOpd(): array
    {
        $r = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('pse@spbe.test');
        $this->e->accept($this->st($r, 'registrasi_pse'));
        $ci = CardInstance::where('service_request_id', $r->id)->where('status', 'open')->where('kind', 'request')->where('purpose', 'card')->firstOrFail();

        return [$r, $ci];
    }

    public function test_tim_menutup_kartu_lalu_tahap_bisa_diselesaikan(): void
    {
        [$r, $ci] = $this->pseWaitingOpd();
        $this->assertSame('waiting_opd', $this->st($r, 'registrasi_pse')->status);

        $this->as('pse@spbe.test');
        $this->post("/kartu/{$ci->id}/tutup", ['reason' => 'Data sudah dikirim lewat surel resmi.'])->assertSessionHasNoErrors()->assertRedirect();

        $ci->refresh();
        $this->assertSame('closed', $ci->status);
        $this->assertSame('Data sudah dikirim lewat surel resmi.', $ci->close_reason);
        $this->assertSame('in_progress', $this->st($r, 'registrasi_pse')->status);
        $this->e->complete($this->st($r, 'registrasi_pse'), null);
        $this->assertSame('done', $this->st($r, 'registrasi_pse')->status);
        $opd = User::where('opd_id', $r->opd_id)->where('role', 'opd')->first();
        $this->assertTrue($opd->notifications()->where('data', 'like', '%Formulir ditutup%')->exists());
    }

    public function test_opd_dan_tim_lain_tidak_bisa_menutup_kartu(): void
    {
        [, $ci] = $this->pseWaitingOpd();
        $opd = User::where('opd_id', ServiceRequest::find($ci->service_request_id)->opd_id)->where('role', 'opd')->first();
        $this->actingAs($opd)->post("/kartu/{$ci->id}/tutup", ['reason' => 'x'])->assertForbidden();
        $this->as('sandi@spbe.test');
        $this->post("/kartu/{$ci->id}/tutup", ['reason' => 'x'])->assertForbidden();
        $this->assertSame('open', $ci->fresh()->status);
    }

    public function test_superadmin_menutup_kartu_tercatat_untuk_tim(): void
    {
        [$r, $ci] = $this->pseWaitingOpd();
        $this->as('superadmin@spbe.test');
        $this->post("/kartu/{$ci->id}/tutup", ['reason' => 'OPD tidak merespons dua minggu.'])->assertSessionHasNoErrors();
        $log = Activity::where('service_request_id', $r->id)->where('action', 'card_closed')->value('description');
        $this->assertStringContainsString('superadmin', $log);
        $this->assertStringContainsString(Team::where('code', 'PSE')->value('name'), $log);
    }

    public function test_kartu_perbaikan_berkas_tidak_bisa_ditutup_tim(): void
    {
        $r = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Surat belum ditandatangani.');
        $ci = CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->firstOrFail();
        $this->post("/kartu/{$ci->id}/tutup", ['reason' => 'x'])->assertSessionHasErrors('card');
        $this->assertSame('open', $ci->fresh()->status);
    }

    public function test_beranda_memisahkan_menunggu_opd_dari_verifikasi(): void
    {
        $r = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Surat belum ditandatangani.');
        $this->assertSame('perbaikan', $r->fresh()->status);

        $this->as('ketua@spbe.test');
        $res = $this->get('/beranda');
        $res->assertInertia(fn (Assert $p) => $p->component('Dashboard/Internal')
            ->where('stats.jeda', fn ($n) => $n >= 1)
            ->where('stats.verifikasi', ServiceRequest::where('status', 'verifikasi')->count()));
        $this->get('/permohonan?tab=semua&status=menunggu_opd')
            ->assertInertia(fn (Assert $p) => $p->where('requests.data', fn ($rows) => collect($rows)->contains('id', $r->id)));
    }

    /** C-1: Konsolidasi menunggu semua tahap fase, termasuk tahap opsional yang tidak tersambung ke tahap lain. */
    public function test_konsolidasi_menunggu_tahap_opsional_yang_tidak_tersambung(): void
    {
        $svc = Service::create(['code' => 'CSA', 'name' => 'Uji C-1', 'is_active' => true]);
        $v = ServiceVersion::create(['service_id' => $svc->id, 'number' => 1, 'status' => 'published', 'published_at' => now(), 'definition' => [
            'verification_mode' => 'manual', 'phases' => [[
                'key' => 'f1', 'name' => 'Fase', 'opened_by' => 'submission', 'ver_cards' => [], 'result_label' => 'Hasil',
                'stages' => [
                    ['key' => 'utama', 'team' => 'SANDI', 'package' => 'sandi-tte', 'name' => 'Utama'],
                    ['key' => 'tambahan', 'team' => 'SANDI', 'package' => 'sandi-tte', 'name' => 'Tambahan', 'optional' => true, 'optional_hint' => 'Bila perlu.'],
                ],
            ]],
        ]]);
        $svc->update(['active_version_id' => $v->id]);
        $r = $this->submit('CSA');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), ['tambahan']);
        $this->as('sandi@spbe.test');
        foreach (['utama', 'tambahan'] as $k) {
            $this->e->accept($this->st($r, $k));
        }
        $this->respondAll($r);
        $this->as('sandi@spbe.test');
        $this->e->complete($this->st($r, 'utama'), null);
        $this->assertNotSame('ready', $this->st($r, 'f1.kons')->status);
        $this->e->complete($this->st($r, 'tambahan'), null);
        $this->assertSame('ready', $this->st($r, 'f1.kons')->status);
    }

    public function test_fase_tanpa_tahap_tim_tidak_lolos_pemeriksaan(): void
    {
        $issues = app(DefinitionValidator::class)->validate(['verification_mode' => 'manual', 'phases' => [
            ['key' => 'f1', 'name' => 'Kosong', 'opened_by' => 'submission', 'stages' => []],
        ]]);
        $this->assertContains('Bagian Kosong belum punya langkah tim.', array_column($issues, 'message'));
    }

    public function test_kode_layanan_dari_nama(): void
    {
        $this->assertSame('PDA', ServiceBuilderController::codeFor('Publikasi data aplikasi'));
        $this->assertSame('PSE2', ServiceBuilderController::codeFor('Pendaftaran sistem elektronik'));
        $this->assertSame('PALDS', ServiceBuilderController::codeFor('Peminjaman alat dan layanan dukungan siaran'));
    }

    public function test_unggahan_terlalu_besar_kembali_dengan_pesan(): void
    {
        Route::post('/_uji/terlalu-besar', fn () => throw new PostTooLargeException)->middleware('web');
        $this->as('opd.bkd@spbe.test');
        $this->from('/beranda')->post('/_uji/terlalu-besar')->assertRedirect('/beranda')
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Batas unggah '.Uploads::label()));
    }
}

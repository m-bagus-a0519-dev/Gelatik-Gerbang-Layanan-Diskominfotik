<?php

namespace Tests\Feature\Workflow;

use App\Models\FeatureSwitch;
use App\Models\ServiceRequest;
use App\Models\User;

/** Bahan kerja di "Tindakan Anda" (docs/28 B1): catatan langkah sebelumnya, isian OPD, dan kiriman tim lain. */
class BahanLangkahTest extends WorkflowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Kondisi bawaan aplikasi: isian OPD terbaca semua tim di alur (docs/28 R6).
        FeatureSwitch::where('key', 'penerima_isian')->first()->update(['status' => 'inactive']);
    }

    private function langkah(ServiceRequest $r, string $email, string $key): array
    {
        $page = $this->actingAs(User::where('email', $email)->firstOrFail())->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props'];

        return collect($page['stages'])->firstWhere('key', $key);
    }

    public function test_tim_menerima_isian_opd_dan_catatan_verifikasi_sebelum_mulai(): void
    {
        $r = $this->submit('SUB');
        $key = $r->stages()->where('type', 'team')->firstOrFail()->stage_key;
        $email = $this->st($r, $key)->team->members()->firstOrFail()->email;
        $this->as('verifikasi@spbe.test');
        $this->assertSame([], $this->langkah($r, $email, $key)['notes'], 'Belum ada catatan sebelum berkas diperiksa');

        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), [], 'Mohon didahulukan.');
        $s = $this->langkah($r, $email, $key);

        $this->assertSame('ready', $s['status']);
        $this->assertSame(['Mohon didahulukan.'], array_column($s['notes'], 'note'));
        $this->assertNotEmpty($s['inputs'], 'Isian OPD ikut ke langkah tim');
    }

    public function test_catatan_antartim_tidak_terkirim_ke_opd(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), [], 'Catatan internal.');
        $key = $r->stages()->where('type', 'team')->firstOrFail()->stage_key;

        $this->assertSame([], $this->langkah($r, 'opd.bkd@spbe.test', $key)['notes']);
        $this->get("/permohonan/{$r->id}")->assertDontSee('Catatan internal.');
    }

    public function test_catatan_hanya_dari_jalurnya_sendiri(): void
    {
        $r = $this->submit('APP');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), [], 'Untuk yang menunggu berkas.');

        // Telaah data mulai bersamaan dengan pemeriksaan berkas, jadi bukan langkah sesudahnya.
        $this->assertSame([], $this->langkah($r, 'ids@spbe.test', 'telaah_data')['notes']);
    }
}

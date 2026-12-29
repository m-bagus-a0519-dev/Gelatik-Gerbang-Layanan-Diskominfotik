<?php

namespace Tests\Feature\Workflow;

use App\Models\Package;
use App\Models\RequestStage;
use App\Models\ServiceRequest;
use App\Models\StagePart;
use App\Models\Team;
use App\Models\User;
use App\Support\TaskUsage;
use App\Workflow\PackageSet;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** U3: editor tugas tim (kebutuhan, hasil kerja, bagian sub-tim), penunjukan banyak orang, dan simpan draf. */
class TugasTimU3Test extends WorkflowTestCase
{
    private function ready(): array
    {
        $r = $this->submit('UKT');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $s = $this->st($r, 'uji_terpadu');
        $this->as('koordinator.kiuf@spbe.test');
        $this->e->accept($s);

        return [$r, $this->st($r, 'uji_terpadu')];
    }

    private function laporan(string $n): array
    {
        return ["laporan_{$n}" => UploadedFile::fake()->create("{$n}.pdf", 5)];
    }

    private function id(string $email): int
    {
        return User::where('email', $email)->value('id');
    }

    public function test_bagian_dibuat_dari_paket_dan_langsung_selesai_bila_semua_selesai(): void
    {
        [$r, $s] = $this->ready();
        $this->assertSame(['fungsi', 'keamanan'], $s->parts()->orderBy('id')->pluck('part_key')->all());

        $this->as('uji.fungsi@spbe.test');
        $this->e->completePart($s, 'fungsi', $this->laporan('fungsi'), 'ok');
        $this->assertNotSame('done', $this->st($r, 'uji_terpadu')->status, 'Masih ada bagian lain');

        $this->as('uji.keamanan@spbe.test');
        $this->e->completePart($s->fresh(), 'keamanan', $this->laporan('keamanan'));
        $this->assertSame('done', $this->st($r, 'uji_terpadu')->status, 'Selesai otomatis');
    }

    /** docs/28 R4: pada tugas yang dibagi, kiriman untuk tim berikutnya diperiksa di bagian terakhir; melewati bagian tidak ditahan. */
    public function test_bagian_terakhir_wajib_mengirim_bila_tim_berikutnya_punya_syarat(): void
    {
        [$r, $s] = $this->ready();
        $s->parts()->update(['output_keys' => []]);
        Package::where('code', 'infra-rapat')->update(['requirements' => 'Hasil uji']);
        Package::where('code', 'kiuf-uji-terpadu')->update(['outputs' => []]);
        $def = $r->version->definition;
        $def['phases'][0]['stages'][] = ['key' => 'sesudah', 'team' => 'INFRA', 'package' => 'infra-rapat', 'name' => 'Sesudah', 'after' => ['uji_terpadu']];
        $r->version->update(['definition' => $def, 'package_snapshot' => PackageSet::take($def)]);
        RequestStage::create(['service_request_id' => $r->id, 'phase_key' => 'f1', 'stage_key' => 'sesudah', 'type' => 'team', 'name' => 'Sesudah', 'status' => 'waiting',
            'after' => ['uji_terpadu'], 'team_id' => Team::where('code', 'INFRA')->value('id'), 'package_id' => Package::where('code', 'infra-rapat')->value('id')]);
        $this->as('koordinator.kiuf@spbe.test');
        $this->e->completePart($s->fresh(), 'fungsi');
        try {
            $this->e->completePart($s->fresh(), 'keamanan');
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException $e) {
            $this->assertSame(['handover'], array_keys($e->errors()));
        }
        $this->assertSame('pending', StagePart::where('request_stage_id', $s->id)->where('part_key', 'keamanan')->value('status'));
        $this->e->completePart($s->fresh(), 'keamanan', [], 'Hasil uji: aman');
        $this->assertSame('done', $this->st($r, 'uji_terpadu')->status);
    }

    public function test_selesai_langsung_ditolak_pada_tahap_yang_dibagi(): void
    {
        [, $s] = $this->ready();
        $this->as('koordinator.kiuf@spbe.test');
        $this->expectException(ValidationException::class);
        $this->e->complete($s, null, 'berhasil', null, $this->laporan('fungsi') + $this->laporan('keamanan'));
    }

    public function test_bagian_tidak_bisa_diselesaikan_dua_kali_atau_tanpa_hasil_wajib(): void
    {
        [, $s] = $this->ready();
        $this->as('uji.fungsi@spbe.test');
        try {
            $this->e->completePart($s, 'fungsi', [], null);
            $this->fail('Hasil wajib harus ditolak');
        } catch (ValidationException) {
            $this->assertSame('pending', StagePart::where('part_key', 'fungsi')->value('status'));
        }
        $this->e->completePart($s, 'fungsi', $this->laporan('fungsi'));
        $this->expectException(ValidationException::class);
        $this->e->completePart($s->fresh(), 'fungsi', $this->laporan('fungsi'));
    }

    public function test_koordinator_melewati_bagian_dengan_alasan_dan_tugas_selesai(): void
    {
        [$r, $s] = $this->ready();
        $this->as('uji.fungsi@spbe.test');
        $this->e->completePart($s, 'fungsi', $this->laporan('fungsi'));
        $this->as('koordinator.kiuf@spbe.test');
        $this->post("/tahap/{$s->id}/bagian/keamanan/lewati", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/tahap/{$s->id}/bagian/keamanan/lewati", ['reason' => 'Tidak ada fitur sensitif'])->assertSessionHasNoErrors();
        $this->assertSame('skipped', StagePart::where('part_key', 'keamanan')->value('status'));
        $this->assertSame('done', $this->st($r, 'uji_terpadu')->status);
    }

    public function test_anggota_biasa_tidak_boleh_melewati_atau_menunjuk(): void
    {
        [, $s] = $this->ready();
        $this->as('uji.fungsi@spbe.test');
        $this->post("/tahap/{$s->id}/bagian/keamanan/lewati", ['reason' => 'x'])->assertForbidden();
        $this->post("/tahap/{$s->id}/tunjuk", ['user_ids' => [$this->id('uji.fungsi@spbe.test')]])->assertForbidden();
        $this->assertSame('pending', StagePart::where('part_key', 'keamanan')->value('status'));
    }

    public function test_orang_luar_tim_tidak_boleh_menyelesaikan_bagian(): void
    {
        [, $s] = $this->ready();
        $this->as('opd.bkd@spbe.test');
        $this->post("/tahap/{$s->id}/bagian/fungsi/selesai", [])->assertForbidden();
        $this->post("/tahap/{$s->id}/draf", ['note' => 'x', 'part' => 'fungsi'])->assertForbidden();
    }

    public function test_penunjukan_banyak_orang_menjadi_penanda_bukan_kunci(): void
    {
        [$r, $s] = $this->ready();
        $this->as('koordinator.kiuf@spbe.test');
        $a = $this->id('uji.keamanan@spbe.test');
        $b = $this->id('uji.keamanan2@spbe.test');
        $this->post("/tahap/{$s->id}/tunjuk", ['part' => 'keamanan', 'user_ids' => [$a, $b]])->assertSessionHasNoErrors();
        $this->assertSame(2, $s->designations()->count());
        $this->assertTrue(User::find($a)->notifications->contains(fn ($n) => str_contains($n->data['title'] ?? json_encode($n->data), 'ditunjuk')), 'Yang ditunjuk diberi tahu');

        // Anggota yang tidak ditunjuk (Lina, sub-tim fungsi) tetap tidak punya hak di bagian lain, tetapi Rahmat (ditunjuk) dan
        // Yusuf sama-sama sub-tim keamanan: penanda tidak mengunci.
        $this->as('uji.fungsi@spbe.test');
        $this->e->completePart($s, 'fungsi', $this->laporan('fungsi'));
        $this->as('uji.keamanan2@spbe.test');
        $this->e->completePart($s->fresh(), 'keamanan', $this->laporan('keamanan'));
        $this->assertSame('done', $this->st($r, 'uji_terpadu')->status);
        $this->assertStringContainsString('ditunjuk', $r->activities()->latest('id')->get()->pluck('description')->implode(' '));
    }

    public function test_penunjukan_ke_orang_di_luar_tim_ditolak(): void
    {
        [, $s] = $this->ready();
        $this->as('koordinator.kiuf@spbe.test');
        $this->post("/tahap/{$s->id}/tunjuk", ['part' => 'keamanan', 'user_ids' => [$this->id('uji.fungsi@spbe.test')]])->assertSessionHasErrors('user_ids');
        $this->post("/tahap/{$s->id}/tunjuk", ['part' => 'keamanan', 'user_ids' => [$this->id('opd.bkd@spbe.test')]])->assertSessionHasErrors('user_ids');
        $this->assertSame(0, $s->designations()->count());
    }

    public function test_draf_tersimpan_dan_hilang_saat_bagian_selesai(): void
    {
        [, $s] = $this->ready();
        $this->as('uji.fungsi@spbe.test');
        $this->post("/tahap/{$s->id}/draf", ['part' => 'fungsi', 'note' => 'setengah jalan', 'links' => ['laporan_fungsi' => 'https://x.go.id/l']])->assertSessionHasNoErrors();
        $this->assertSame('setengah jalan', StagePart::where('part_key', 'fungsi')->first()->draft['note']);
        $this->e->completePart($s, 'fungsi', $this->laporan('fungsi'));
        $this->assertNull(StagePart::where('part_key', 'fungsi')->first()->draft);
        $this->expectException(ValidationException::class);
        $this->e->saveDraft($s->fresh(), 'fungsi', ['note' => 'terlambat']);
    }

    public function test_draf_ditolak_sebelum_tahap_dimulai_dan_untuk_bagian_asing(): void
    {
        $r = $this->submit('UKT');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $s = $this->st($r, 'uji_terpadu');
        $this->as('koordinator.kiuf@spbe.test');
        try {
            $this->e->saveDraft($s, null, ['note' => 'x']);
            $this->fail('Draf sebelum diterima harus ditolak');
        } catch (ValidationException) {
        }
        $this->e->accept($s);
        $this->expectException(ValidationException::class);
        $this->e->saveDraft($s->fresh(), 'tidak-ada', ['note' => 'x']);
    }

    public function test_anggota_sub_tim_melihat_permohonan(): void
    {
        [$r] = $this->ready();
        $this->as('uji.keamanan@spbe.test');
        $this->assertTrue(ServiceRequest::visibleTo(auth()->user())->whereKey($r->id)->exists());
        $this->as('uji.fungsi@spbe.test');
        $this->get("/permohonan/{$r->id}")->assertOk();
    }

    private function simpan(Package $p, array $over = []): \Illuminate\Testing\TestResponse
    {
        $this->as('superadmin@spbe.test');
        $o = fn ($k, $req = true, $off = true) => ['key' => $k, 'label' => ucfirst($k), 'required' => $req, 'official' => $off];
        $base = ['name' => $p->name, 'description' => '', 'is_active' => true, 'items' => [], 'cards' => [],
            'request_detail' => 'Bahan uji', 'requirements' => 'Laporan awal',
            'outputs' => [$o('hasil_a'), $o('hasil_b', false, false)],
            'parts' => [['key' => 'a', 'name' => 'Bagian A', 'team_id' => Team::where('code', 'KIUF-FUNGSI')->value('id'), 'outputs' => ['hasil_a']]]];

        return $this->put("/paket/{$p->id}", array_replace($base, $over));
    }

    public function test_editor_menyimpan_tulisan_dan_bagian(): void
    {
        $p = Package::where('code', 'kiuf-uji-terpadu')->first();
        $this->simpan($p)->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(['Bahan uji', 'Laporan awal'], [$p->request_detail, $p->requirements]);
        $this->assertSame('a', $p->parts[0]['key']);
    }

    public function test_editor_menolak_bagian_yang_tidak_sah(): void
    {
        $p = Package::where('code', 'kiuf-uji-terpadu')->first();
        $fungsi = Team::where('code', 'KIUF-FUNGSI')->value('id');
        $asing = Team::where('code', 'IDS')->value('id');
        $this->simpan($p, ['parts' => [['key' => 'a', 'name' => 'A', 'team_id' => $asing, 'outputs' => ['hasil_a']]]])->assertSessionHasErrors('parts');
        $this->simpan($p, ['parts' => [['key' => 'a', 'name' => 'A', 'team_id' => $fungsi, 'outputs' => ['hasil_a']], ['key' => 'b', 'name' => 'B', 'team_id' => $fungsi, 'outputs' => ['hasil_a']]]])->assertSessionHasErrors('parts');
        $this->simpan($p, ['parts' => [['key' => 'a', 'name' => 'A', 'team_id' => $fungsi, 'outputs' => ['tidak_ada']]]])->assertSessionHasErrors('parts');
        $this->simpan($p, ['parts' => [['key' => 'a', 'name' => 'A', 'team_id' => $fungsi, 'outputs' => []]]])->assertSessionHasErrors('parts');
        $this->simpan($p, ['requirements' => str_repeat('x', 4001)])->assertSessionHasErrors('requirements');
        $this->assertNotSame('hasil_a', $p->fresh()->outputs[0]['key'] ?? null);
    }

    public function test_pemakaian_tugas_di_layanan_aktif(): void
    {
        $p = Package::where('code', 'kiuf-uji-terpadu')->first();
        $rows = TaskUsage::for($p);
        $this->assertNotEmpty($rows);
        $row = collect($rows)->firstWhere('service', 'Uji kesesuaian terpadu');
        $this->assertNotNull($row);
        $this->assertContains('Laporan uji fungsi terpadu', $row['to_opd']);
    }
}

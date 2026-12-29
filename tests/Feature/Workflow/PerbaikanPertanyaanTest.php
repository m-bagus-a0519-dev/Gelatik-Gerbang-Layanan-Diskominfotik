<?php

namespace Tests\Feature\Workflow;

use App\Integration\RequestContent;
use App\Models\CardInstance;
use App\Models\FeatureSwitch;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\RequestExport;
use App\Workflow\AnswerRepair;
use Illuminate\Http\UploadedFile;

/** Tim Verifikasi menunjuk jawaban yang salah; jawaban barunya menggantikan yang lama untuk semua tim (uji 29 Des, F1). */
class PerbaikanPertanyaanTest extends WorkflowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FeatureSwitch::where('key', 'penerima_isian')->first()->update(['status' => 'inactive']);
    }

    private function langkah(ServiceRequest $r, string $email, string $key): array
    {
        $page = $this->actingAs(User::where('email', $email)->firstOrFail())->get("/permohonan/{$r->id}")->assertOk()->viewData('page')['props'];

        return collect($page['stages'])->firstWhere('key', $key);
    }

    /** Nama berkas surat yang terbaca di bahan satu langkah. */
    private function berkas(array $langkah): array
    {
        return collect($langkah['inputs'])->flatMap(fn ($g) => $g['components'])->where('type', 'upload')->pluck('value.name')->filter()->values()->all();
    }

    private function formulir(ServiceRequest $r): CardInstance
    {
        return CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->where('status', 'open')->firstOrFail();
    }

    private function ref(ServiceRequest $r, string $type): string
    {
        return collect(AnswerRepair::offer($r, $this->st($r, 'f1.ver')))->firstWhere('type', $type)['ref'];
    }

    private function kembalikan(ServiceRequest $r, array $fields)
    {
        $this->as('verifikasi@spbe.test');

        return $this->post("/tahap/{$this->st($r, 'f1.ver')->id}/return", ['note' => 'Surat belum ditandatangani', 'fields' => $fields]);
    }

    private function tim(ServiceRequest $r): array
    {
        $s = $r->stages()->where('type', 'team')->firstOrFail();

        return [$s->team->members()->firstOrFail()->email, $s->stage_key];
    }

    public function test_berkas_baru_menggantikan_yang_lama_untuk_semua_tim(): void
    {
        $r = $this->submit('SUB');
        $this->kembalikan($r, [$this->ref($r, 'upload')])->assertSessionHasNoErrors();
        $ci = $this->formulir($r);
        $key = $ci->components[0]['key'];

        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['values' => ['catatan' => 'Sudah']])->assertSessionHasErrors("values.{$key}");
        // Penjelasan tidak wajib bila yang diminta jelas.
        $this->post("/kartu/{$ci->id}/respons", ['files' => [$key => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();

        $ver = $this->langkah($r, 'verifikasi@spbe.test', 'f1.ver');
        $this->assertSame(['baru.pdf'], $this->berkas($ver));
        $this->assertSame('baru.pdf', collect($ver['actions'])->firstWhere('type', 'verify')['checks'][0]['value']['name']);
        $this->e->verify($this->st($r, 'f1.ver'), []);
        $this->assertSame(['baru.pdf'], $this->berkas($this->langkah($r, ...$this->tim($r))));

        // Yang lama tetap ada di formulir perbaikan, di unduhan, dan API membaca yang baru.
        $page = $this->as('opd.bkd@spbe.test') ? $this->get("/permohonan/{$r->id}")->viewData('page')['props'] : [];
        $this->assertSame('a.pdf', collect($page['cards'])->firstWhere('purpose', 'perbaikan')['components'][0]['before']['name']);
        $asal = collect(RequestContent::detail($r->fresh(), 6)['formulir'])->firstWhere('judul', $r->cards()->where('purpose', 'service')->first()->title);
        $this->assertContains('baru.pdf', collect($asal['isian'])->pluck('berkas.nama')->all());
        $zip = new \ZipArchive;
        $zip->open($path = RequestExport::build($r->fresh(), User::where('email', 'verifikasi@spbe.test')->first()));
        $names = implode(' ', array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1)));
        $zip->close();
        @unlink($path);
        $this->assertStringContainsString('baru.pdf', $names);
        $this->assertStringContainsString('a.pdf', $names);
    }

    public function test_jawaban_bukan_berkas_bisa_dibetulkan_dari_jawaban_lama(): void
    {
        $r = $this->submit('SUB');
        $asal = $r->cards()->where('purpose', 'service')->firstOrFail();
        $asal->update(['components' => [...$asal->components, ['key' => 'nip', 'type' => 'text', 'label' => 'NIP', 'required' => true]], 'responses' => $asal->responses + ['nip' => '123']]);
        $this->kembalikan($r, ["{$asal->id}:nip"])->assertSessionHasNoErrors();
        $ci = $this->formulir($r);

        $this->as('opd.bkd@spbe.test');
        $kartu = collect($this->get("/permohonan/{$r->id}")->viewData('page')['props']['cards'])->firstWhere('id', $ci->id);
        $this->assertSame('123', $kartu['components'][0]['initial']);
        $this->post("/kartu/{$ci->id}/respons", ['values' => [$ci->components[0]['key'] => '456']])->assertSessionHasNoErrors();
        $this->assertSame('456', $asal->fresh()->responses['nip']);
        $this->assertArrayHasKey('surat', $asal->fresh()->responses, 'Jawaban lain tidak berubah');
    }

    public function test_pertanyaan_yang_bergantung_ikut_ditanyakan(): void
    {
        $r = $this->submit('SUB');
        $asal = $r->cards()->where('purpose', 'service')->firstOrFail();
        $asal->update(['components' => [...$asal->components,
            ['key' => 'punya', 'type' => 'toggle', 'label' => 'Sudah punya?', 'required' => true],
            ['key' => 'alamat', 'type' => 'text', 'label' => 'Alamat', 'required' => true, 'show_if' => ['key' => 'punya', 'value' => true]]],
            'responses' => $asal->responses + ['punya' => false, 'alamat' => null]]);
        $this->assertNotContains('Alamat', array_column(AnswerRepair::offer($r, $this->st($r, 'f1.ver')), 'label'), 'Yang tidak tampil ke OPD tidak ditawarkan');
        $this->kembalikan($r, ["{$asal->id}:punya"])->assertSessionHasNoErrors();
        $ci = $this->formulir($r);
        [$punya, $alamat] = array_column($ci->components, 'key');

        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['values' => [$punya => true]])->assertSessionHasErrors("values.{$alamat}");
        $this->post("/kartu/{$ci->id}/respons", ['values' => [$punya => true, $alamat => 'a.go.id']])->assertSessionHasNoErrors();
        $this->assertSame('a.go.id', $asal->fresh()->responses['alamat']);
    }

    public function test_jawaban_lama_isian_rahasia_tidak_disalin(): void
    {
        $r = $this->submit('SUB');
        $asal = $r->cards()->where('purpose', 'service')->firstOrFail();
        $asal->update(['components' => [...$asal->components, ['key' => 'sandi', 'type' => 'text', 'label' => 'Kata sandi uji', 'secret' => true]], 'responses' => $asal->responses + ['sandi' => 'lama-rahasia']]);
        $this->kembalikan($r, ["{$asal->id}:sandi"])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('lama-rahasia', json_encode($this->formulir($r)->components));
        $this->assertTrue($this->formulir($r)->components[0]['secret']);
    }

    public function test_pilihan_yang_tidak_ada_ditolak(): void
    {
        $r = $this->submit('SUB');
        $lain = $this->submit('SUB');
        $this->kembalikan($r, [$this->ref($lain, 'upload')])->assertSessionHasErrors('fields');
        $this->kembalikan($r, ['0:surat'])->assertSessionHasErrors('fields');
        $this->assertFalse(CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->exists());
        $this->assertNotSame('waiting_opd', $this->st($r, 'f1.ver')->status);
    }

    public function test_perbaikan_tanpa_menunjuk_pertanyaan_tetap_sampai_ke_tim(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Tambahkan lampiran', true);
        $ci = $this->formulir($r);
        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['values' => ['catatan' => 'Ini lampirannya'], 'files' => ['berkas' => UploadedFile::fake()->create('lampiran.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), []);
        $this->assertContains('lampiran.pdf', $this->berkas($this->langkah($r, ...$this->tim($r))));
    }

    /** Permohonan yang sudah lolos pemeriksaan, beserta langkah tim pertamanya; pengguna aktif = anggota tim itu. */
    private function diTim(): array
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), []);
        [$email, $key] = $this->tim($r);
        $this->as($email);

        return [$r, $this->st($r, $key), $email];
    }

    private function pesan(ServiceRequest $r): ?CardInstance
    {
        return CardInstance::where('service_request_id', $r->id)->where('purpose', 'card')->where('kind', 'request')->where('status', 'open')->first();
    }

    public function test_tim_teknis_juga_bisa_meminta_jawaban_diganti(): void
    {
        [$r, $s, $email] = $this->diTim();
        $fields = collect($this->langkah($r, $email, $s->stage_key)['actions'])->firstWhere('type', 'send_back')['fields'];
        $ref = collect($fields)->firstWhere('type', 'upload')['ref'];
        $this->post("/tahap/{$s->id}/send-back", ['target' => '@opd', 'note' => 'Surat salah', 'fields' => [$ref]])->assertSessionHasNoErrors();
        $ci = $this->pesan($r);

        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['files' => [$ci->components[0]['key'] => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(['baru.pdf'], $this->berkas($this->langkah($r, $email, $s->stage_key)), 'Tampil sekali, di pertanyaan aslinya');
    }

    public function test_tim_teknis_tidak_bisa_meminta_isian_rahasia_tim_lain(): void
    {
        [$r, $s] = $this->diTim();
        $asal = $r->cards()->where('purpose', 'service')->firstOrFail();
        $asal->update(['components' => [...$asal->components, ['key' => 'sandi', 'type' => 'text', 'label' => 'Kata sandi uji', 'secret' => true, 'recipients' => ['IDS']]], 'responses' => $asal->responses + ['sandi' => 'x']]);
        $this->assertNotContains('Kata sandi uji', array_column(AnswerRepair::offer($r, $s), 'label'));
        $this->post("/tahap/{$s->id}/send-back", ['target' => '@opd', 'note' => 'Ganti', 'fields' => ["{$asal->id}:sandi"]])->assertSessionHasErrors('fields');
        $this->assertNull($this->pesan($r));
    }

    public function test_jawaban_bebas_untuk_satu_tim_terbaca_tim_sesudahnya(): void
    {
        [$r, $s, $email] = $this->diTim();
        $lanjut = $s->replicate(['draft'])->fill(['stage_key' => 'lanjut', 'after' => [$s->stage_key], 'status' => 'waiting']);
        $lanjut->save();
        $lepas = $s->replicate(['draft'])->fill(['stage_key' => 'lepas', 'after' => ['f1.ver'], 'status' => 'waiting']);
        $lepas->save();
        $this->post("/tahap/{$s->id}/send-back", ['target' => '@opd', 'note' => 'Alamat IP berapa?'])->assertSessionHasNoErrors();
        $this->as('opd.bkd@spbe.test');
        $ci = $this->pesan($r);
        $this->post("/kartu/{$ci->id}/respons", ['values' => [$ci->components[0]['key'] => '10.0.0.7']])->assertSessionHasNoErrors();

        $baca = fn (string $key) => json_encode($this->langkah($r, $email, $key)['inputs']);
        $this->assertStringContainsString('10.0.0.7', $baca($s->stage_key));
        $this->assertStringContainsString('10.0.0.7', $baca('lanjut'));
        $this->assertStringNotContainsString('10.0.0.7', $baca('lepas'), 'Langkah yang bukan sesudahnya tidak ikut menerima');
    }

    /** Uji 30 Des, G1: koreksi lewat Tim Verifikasi mengganti jawaban aslinya, dan pengembalinya disebut dengan benar. */
    public function test_kembalikan_lewat_verifikasi_juga_mengganti_jawaban_lama(): void
    {
        [$r, $s, $email] = $this->diTim();
        $aksi = collect($this->langkah($r, $email, $s->stage_key)['actions'])->firstWhere('type', 'send_back');
        $this->assertTrue(collect($aksi['targets'])->firstWhere('key', 'f1.ver')['asks_opd']);
        $ref = collect($aksi['fields'])->firstWhere('type', 'upload')['ref'];
        $this->post("/tahap/{$s->id}/send-back", ['target' => 'f1.ver', 'note' => 'Surat salah', 'fields' => ['0:surat']])->assertSessionHasErrors('fields');
        $this->assertSame('done', $this->st($r, 'f1.ver')->status, 'Pilihan yang ditolak tidak membuka lagi pemeriksaan');

        $this->post("/tahap/{$s->id}/send-back", ['target' => 'f1.ver', 'note' => 'Surat salah', 'fields' => [$ref]])->assertSessionHasNoErrors();
        $ci = $this->formulir($r);
        $this->assertStringContainsString($s->team->name, $ci->message);
        $this->assertStringContainsString("{$s->team->name} mengembalikan berkas", $r->activities()->where('action', 'returned_to_opd')->firstOrFail()->description);

        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['files' => [$ci->components[0]['key'] => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(['baru.pdf'], $this->berkas($this->langkah($r, $email, $s->stage_key)));
    }

    /** Uji 30 Des, G4: jawaban di formulir milik tugas tim bisa diminta diganti, dan lampiran tetap bisa dikirim. */
    public function test_jawaban_formulir_tugas_tim_bisa_diganti_beserta_lampiran(): void
    {
        $r = $this->submit('INS');
        $s = $this->st($r, 'tanggap');
        $kartu = $r->cards()->whereNotNull('card_id')->where('request_stage_id', $s->id)->firstOrFail();
        $isian = collect($kartu->components)->first(fn ($c) => in_array($c['type'], ['note', 'text'], true));
        $email = $s->team->members()->firstOrFail()->email;
        $this->assertContains("{$kartu->id}:{$isian['key']}", array_column(collect($this->langkah($r, $email, 'tanggap')['actions'])->firstWhere('type', 'send_back')['fields'], 'ref'));

        $this->as($email);
        $this->post("/tahap/{$s->id}/send-back", ['target' => '@opd', 'note' => 'Kurang jelas', 'fields' => ["{$kartu->id}:{$isian['key']}"]])->assertSessionHasNoErrors();
        $ci = $this->pesan($r);
        $lampiran = collect($ci->components)->firstWhere('key', 'lampiran');
        $this->assertFalse($lampiran['required']);
        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['values' => [$ci->components[0]['key'] => 'Kronologi baru'], 'files' => ['lampiran' => UploadedFile::fake()->create('layar.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame('Kronologi baru', $kartu->fresh()->responses[$isian['key']]);
        $this->assertContains('layar.pdf', $this->berkas($this->langkah($r, $email, 'tanggap')));
    }

    public function test_formulir_tugas_cabang_lain_tidak_ditawarkan(): void
    {
        [$r, $s] = $this->diTim();
        $lain = $s->replicate(['draft'])->fill(['stage_key' => 'lepas', 'after' => ['f1.ver'], 'status' => 'in_progress']);
        $lain->save();
        $asal = $r->cards()->where('purpose', 'service')->firstOrFail();
        $kartu = $asal->replicate()->fill(['request_stage_id' => $lain->id, 'purpose' => 'card', 'card_id' => \App\Models\Card::value('id'), 'title' => 'Formulir cabang lain']);
        $kartu->save();
        $this->assertNotContains('Formulir cabang lain', array_column(AnswerRepair::offer($r->fresh(), $s), 'card'));
        $this->assertContains('Formulir cabang lain', array_column(AnswerRepair::offer($r->fresh(), $lain), 'card'));
    }

    public function test_verifikator_bisa_mewajibkan_berkas_tambahan_bersama_jawaban_yang_diganti(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Ganti dan lampirkan', true, [$this->ref($r, 'upload')]);
        $this->assertTrue(collect($this->formulir($r)->components)->firstWhere('key', 'berkas')['required']);
    }
}

<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;
use Illuminate\Validation\ValidationException;

/** docs/28 R2: Tim Verifikasi wajib di awal dan akhir sebelum terbit; layanan darurat diperiksa sambil tim teknis bekerja. */
class VerifikasiWajibTest extends WorkflowTestCase
{
    private function flow(array $edges, array $extra = []): array
    {
        $nodes = [['id' => 'start', 'kind' => 'start'], ['id' => 't1', 'kind' => 'team', 'team' => 'INFRA-DEP', 'package' => 'infra-subdomain'], ['id' => 'end', 'kind' => 'end']];
        foreach (['v1', 'v2'] as $v) {
            if (str_contains(implode(' ', $edges), $v)) {
                $nodes[] = ['id' => $v, 'kind' => 'verif'];
            }
        }

        return ['front_forms' => true, 'nodes' => $nodes, 'edges' => array_map(fn ($e) => array_combine(['from', 'to'], explode('>', $e)), $edges)] + $extra;
    }

    private function draft(): array
    {
        $this->as('adminweb@spbe.test');
        $this->post('/penyusun', ['name' => 'Uji wajib verifikasi'])->assertRedirect();
        $svc = Service::where('name', 'Uji wajib verifikasi')->firstOrFail();
        $v = $svc->versions()->first();

        return [$svc, $v, "/penyusun/{$svc->id}/versi/{$v->id}"];
    }

    private function save(string $url, array $flow): void
    {
        $this->put($url, ['definition' => ['flow' => $flow], 'service' => ['name' => 'Uji wajib verifikasi']])->assertSessionHasNoErrors();
    }

    public function test_layanan_baru_sudah_berisi_tim_verifikasi_di_awal_dan_akhir(): void
    {
        [$svc, $v, $url] = $this->draft();
        $flow = $v->definition['flow'];
        $this->assertSame(['start', 'verif', 'verif', 'end'], array_column($flow['nodes'], 'kind'));

        // Cukup menaruh satu tim di antaranya.
        $flow['nodes'][] = ['id' => 't1', 'kind' => 'team', 'team' => 'INFRA-DEP', 'package' => 'infra-subdomain'];
        $flow['edges'] = [...$flow['edges'], ['from' => 'v1', 'to' => 't1'], ['from' => 't1', 'to' => 'v2']];
        $this->save($url, $flow);
        $this->post("{$url}/terbitkan")->assertSessionHas('success');
        $this->assertSame($v->id, $svc->fresh()->active_version_id);
    }

    public function test_tanpa_verifikasi_di_awal_atau_akhir_ditolak_terbit_tetapi_draf_tersimpan(): void
    {
        [, $v, $url] = $this->draft();
        $cases = [
            [['start>t1'], ['start', 'end']],
            [['start>v1', 'v1>t1'], ['end']],
            [['start>t1', 't1>v2'], ['start']],
            [['start>v1', 'v1>t1', 't1>v2'], []],
        ];
        foreach ($cases as [$edges, $nodes]) {
            $flow = $this->flow($edges);
            $res = $this->postJson("{$url}/periksa", ['definition' => ['flow' => $flow]])->assertOk();
            $this->assertSame($nodes, array_column(DefinitionValidator::errors($res->json('issues')), 'node'), implode(' ', $edges));
            $this->assertTrue($res->json('can_test'), 'Uji jalan tetap boleh');
            $this->save($url, $flow);
            $this->post("{$url}/terbitkan")->assertSessionHas($nodes ? 'error' : 'success');
            $this->assertSame($nodes ? 'draft' : 'published', $v->fresh()->status);
        }
    }

    private function emergency(): ServiceRequest
    {
        [$svc, , $url] = $this->draft();
        $this->save($url, $this->flow(['start>v1', 'start>t1', 'v1>v2', 't1>v2'], ['emergency' => true]));
        $this->post("{$url}/terbitkan")->assertSessionHas('success');

        return $this->submit($svc->fresh()->code);
    }

    public function test_darurat_bersamaan_dan_hasil_menunggu_berkas_yang_menyusul(): void
    {
        $r = $this->emergency();
        $this->assertSame(['ready', 'ready'], [$this->st($r, 'f1.ver')->status, $this->st($r, 't1')->status]);
        $this->assertSame('diproses', $r->fresh()->status);

        // Tim teknis selesai dulu; surat masih diminta Tim Verifikasi.
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Mohon kirim surat resminya', true);
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 't1'));
        $outputs = collect(\App\Workflow\StageOutputs::defs($r->fresh(), $this->st($r, 't1')))->where('required', true)->mapWithKeys(fn ($o) => [$o['key'] => 'Isi'])->all();
        $this->e->complete($this->st($r, 't1'), 'Sudah ditangani', 'berhasil', null, $outputs);

        $this->as('verifikasi@spbe.test');
        $this->assertSame('waiting', $this->st($r, 'f1.kons')->status);
        try {
            $this->e->consolidate($this->st($r, 'f1.kons'), 'Hasil', null, 'https://contoh.go.id/hasil', null);
            $this->fail('Hasil akhir tidak boleh dikirim sebelum berkas beres');
        } catch (ValidationException) {
            $this->assertSame(0, $r->results()->count());
        }

        $this->assertSame(1, CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->count());
        $this->respondAll($r);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Hasil', null, 'https://contoh.go.id/hasil', null);
        $this->assertSame('selesai', $r->fresh()->status);
    }

    public function test_darurat_memberi_peringatan_tanpa_menahan_terbit(): void
    {
        $flow = $this->flow(['start>v1', 'v1>t1', 't1>v2'], ['emergency' => true]);
        $flow['nodes'][0]['form'] = ['components' => [['key' => 'surat', 'type' => 'upload', 'label' => 'Surat', 'required' => true, 'field' => 'surat_permohonan']]];
        $issues = FlowTranslator::run(['flow' => $flow])['issues'];
        $this->assertSame([], DefinitionValidator::errors($issues));
        $text = implode(' ', array_column($issues, 'message'));
        $this->assertStringContainsString('masih menunggu berkas diperiksa', $text);
        $this->assertStringContainsString('surat boleh menyusul', $text);
    }
}

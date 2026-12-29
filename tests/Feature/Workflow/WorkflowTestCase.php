<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\RequestStage;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\ApplyFormPresenter;
use App\Workflow\ComponentRules;
use App\Workflow\Definition;
use App\Workflow\WorkflowEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Dasar tes mesin alur: data contoh dari DatabaseSeeder + pembantu untuk mengajukan permohonan,
 * mengambil tahap, dan merespons kartu sebagai OPD. Tes hanya memakai method publik WorkflowEngine.
 */
abstract class WorkflowTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected WorkflowEngine $e;

    /** Berkas contoh dari seeder ditulis ke disk palsu, bukan storage asli. */
    protected function beforeRefreshingDatabase(): void
    {
        Storage::fake();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Sakelar fitur yang dibekukan (default nonaktif sejak 15 Des) dinyalakan agar uji mesin tetap mencakupnya;
        // perilaku saat nonaktif diuji tersendiri di PenyederhanaanTest.
        $this->switchOn('aksi_inventaris', 'penerima_isian', 'opsional_ikut_isian', 'pengingat_titik_tunggu');
        $this->e = app(WorkflowEngine::class);
    }

    protected function as(string $email): User
    {
        $u = User::where('email', $email)->firstOrFail();
        $this->actingAs($u);

        return $u;
    }

    /** Ajukan permohonan dengan semua kartu pengajuan fase pertama terisi. */
    protected function submit(string $code, string $email = 'opd.bkd@spbe.test', array $items = []): ServiceRequest
    {
        $u = $this->as($email);
        $svc = Service::where('code', $code)->firstOrFail();
        $r = ServiceRequest::create(['service_id' => $svc->id, 'service_version_id' => $svc->active_version_id, 'opd_id' => $u->opd_id, 'user_id' => $u->id, 'title' => "Uji {$code}"]);
        $def = Definition::of($svc->activeVersion);
        $vals = $files = [];
        foreach (ApplyFormPresenter::submissionCards($def, $def->phases()[0]) as $c) {
            foreach ($c['components'] as $comp) {
                if (ComponentRules::isDisplay($comp)) {
                    continue;
                }
                if ($comp['type'] === 'upload') {
                    $files[$c['id']][$comp['key']] = UploadedFile::fake()->create('a.pdf', 10);
                } else {
                    $vals[$c['id']][$comp['key']] = $this->sampleValue($comp, 'isi');
                }
            }
        }

        return $this->e->submit($r, $items, $vals, $files);
    }

    protected function st(ServiceRequest $r, string $key): RequestStage
    {
        return $this->e->stage($r->fresh(), $key);
    }

    /** OPD merespons semua kartu permintaan terbuka (opsional: hanya milik satu tahap). */
    protected function respondAll(ServiceRequest $r, ?string $stageKey = null): void
    {
        $u = User::where('opd_id', $r->opd_id)->first();
        $this->actingAs($u);
        $q = CardInstance::where('service_request_id', $r->id)->where('kind', 'request')->where('status', 'open')->orderByRaw("purpose = 'opening'");
        if ($stageKey) {
            $q->whereHas('stage', fn ($s) => $s->where('stage_key', $stageKey));
        }
        foreach ($q->get() as $ci) {
            $this->e->respondCard($ci->fresh(), ...$this->answers($ci), user: $u);
        }
    }

    /** Jawaban yang sah untuk satu komponen. Teks dipakai untuk isian teks biasa. */
    protected function sampleValue(array $c, string $text): mixed
    {
        return match ($c['type']) {
            'choice' => $c['options'][0],
            'multi' => array_slice($c['options'], 0, 2),
            'date' => '2026-12-15',
            'time' => '09:00',
            'email' => 'nama@contoh.go.id',
            'number' => $c['min'] ?? 1,
            'url' => 'https://contoh.lampungprov.go.id',
            'toggle' => true,
            'table' => [array_fill_keys(array_column($c['columns'] ?? [], 'key'), '1')],
            default => $text,
        };
    }

    /** Jawaban contoh untuk semua komponen kartu: [values, files]. */
    protected function answers(CardInstance $ci): array
    {
        $vals = $files = [];
        foreach ($ci->components as $c) {
            if ($c['type'] === 'upload') {
                $files[$c['key']] = UploadedFile::fake()->create('b.pdf', 5);
            } else {
                $vals[$c['key']] = $this->sampleValue($c, 'jawab');
            }
        }

        return [$vals, $files];
    }

    /** Keluaran contoh untuk tahap uji (laporan uji keamanan wajib dilampirkan). */
    protected function outputs(string $stageKey): array
    {
        return str_starts_with($stageKey, 'uji_') ? ['laporan' => UploadedFile::fake()->create("laporan-{$stageKey}.pdf", 8)] : [];
    }

    /** Jalankan fase 1 Pengembangan aplikasi sampai konsolidasi selesai. */
    protected function finishAppPhase1(ServiceRequest $r): void
    {
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->e->complete($this->st($r, 'telaah_data'), null);
        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Surat', null, 'https://x.go.id', null);
    }
}

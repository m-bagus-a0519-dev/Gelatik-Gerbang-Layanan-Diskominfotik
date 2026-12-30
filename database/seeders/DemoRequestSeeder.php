<?php

namespace Database\Seeders;

use App\Models\Card;
use App\Models\CardInstance;
use App\Models\CatalogApp;
use App\Models\Inquiry;
use App\Models\PackageItem;
use App\Models\RequestItem;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\ApplyFormPresenter;
use App\Workflow\ComponentRules;
use App\Workflow\Definition;
use App\Workflow\WorkflowEngine;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/** Permohonan contoh di berbagai titik alur, dijalankan lewat mesin alur yang sama dengan aplikasi. */
class DemoRequestSeeder extends Seeder
{
    private WorkflowEngine $e;

    public function run(): void
    {
        $this->e = app(WorkflowEngine::class);

        // 1. BKD: pengembangan aplikasi, baru diajukan (menunggu verifikasi)
        $this->newApp('opd.bkd@spbe.test', 'Sistem Informasi Cuti Pegawai Online', 3);

        // 2. Dinkes: pengembangan aplikasi di fase serah terima, sebagian uji berjalan
        $r = $this->newApp('opd.dinkes@spbe.test', 'Aplikasi Rujukan Pasien Terpadu', 2);
        $this->as('verifikasi@spbe.test', fn () => $this->e->verify($this->st($r, 'f1.ver'), [], 'Dokumen lengkap. Mohon perhatikan data pasien termasuk data pribadi.'));
        $this->as('ids@spbe.test', function () use ($r) {
            $s = $this->st($r, 'telaah_data');
            $this->e->accept($s);
            foreach (RequestItem::where('service_request_id', $r->id)->get() as $i => $item) {
                $this->e->decideItem($item, $s->fresh(), $i === 0 ? 'approved' : 'rejected', $i === 0 ? 'Akses lewat API SPLP.' : 'Data sudah tersedia di sistem lain.');
            }
            $this->e->complete($s->fresh(), 'Data pasien hanya lewat API terenkripsi.', 'berhasil', '1 data disetujui lewat API, 1 data ditolak.');
        });
        $this->as('verifikasi@spbe.test', fn () => $this->e->consolidate($this->st($r, 'f1.kons'), 'Surat pertimbangan teknis', $this->pdf('pertimbangan-teknis.pdf'), null, 'Pembangunan boleh dimulai.'));
        $this->as('ids@spbe.test', function () use ($r) {
            $s = $this->st($r, 'akses_data');
            $this->e->accept($s);
            $this->respondOpen($r, 'opd.dinkes@spbe.test');
            $this->e->complete($s->fresh(), 'Kredensial API dikirim lewat kanal aman.', 'berhasil', 'Akses API sudah aktif untuk server pengembang.');
        });
        $this->respondOpen($r, 'opd.dinkes@spbe.test'); // kartu serah terima + kartu pembuka fase 2
        $this->as('verifikasi@spbe.test', fn () => $this->e->verify($this->st($r, 'f2.ver'), [], 'Dokumen serah terima lengkap.'));
        $this->as('uji.fungsi@spbe.test', function () use ($r) {
            $s = $this->st($r, 'uji_fungsi');
            $this->e->accept($s);
            $this->respondOpen($r, 'opd.dinkes@spbe.test', 'uji_fungsi');
            $this->e->complete($s->fresh(), 'Semua skenario lolos.', 'berhasil', '24 dari 24 skenario lolos.', ['laporan' => $this->pdf('laporan-uji-fungsi.pdf')]);
        });
        $this->as('uji.integrasi@spbe.test', function () use ($r) {
            $s = $this->st($r, 'uji_integrasi');
            $this->e->accept($s);
            $this->respondOpen($r, 'opd.dinkes@spbe.test', 'uji_integrasi');
        });
        $this->as('uji.beban@spbe.test', fn () => $this->e->accept($this->st($r, 'uji_beban')));
        $this->as('ketua@spbe.test', fn () => Inquiry::create([
            'service_request_id' => $r->id, 'from_user_id' => Auth::id(), 'team_id' => $this->st($r, 'uji_keamanan')->team_id,
            'kind' => 'pertanyaan', 'message' => 'Uji keamanan belum dimulai. Kapan dijadwalkan?',
        ]));

        // 3. Bappeda: subdomain selesai
        $r = $this->newSimple('SUB', 'opd.bappeda@spbe.test', 'Subdomain sakip.lampungprov.go.id', ['subdomain' => 'sakip', 'ip' => '103.10.20.30']);
        $this->as('verifikasi@spbe.test', fn () => $this->e->verify($this->st($r, 'f1.ver'), [], null));
        $this->as('infra@spbe.test', function () use ($r) {
            $s = $this->st($r, 'dns');
            $this->e->accept($s);
            $this->e->complete($s->fresh(), 'Record A dibuat.', 'berhasil', 'sakip.lampungprov.go.id sudah aktif.');
        });
        $this->as('verifikasi2@spbe.test', fn () => $this->e->consolidate($this->st($r, 'f1.kons'), 'Konfirmasi subdomain aktif', null, 'https://sakip.lampungprov.go.id', 'Subdomain aktif dan sudah diuji.'));

        // 4. BKD: subdomain dikembalikan untuk perbaikan
        $r = $this->newSimple('SUB', 'opd.bkd@spbe.test', 'Subdomain simpeg.lampungprov.go.id', ['subdomain' => 'simpeg', 'ip' => '']);
        $this->as('verifikasi@spbe.test', fn () => $this->e->returnToOpd($this->st($r, 'f1.ver'), 'Surat permohonan belum ditandatangani Kepala BKD. Mohon unggah ulang.'));

        // 5. Dinkes: insiden siber (diloloskan otomatis), sedang ditangani
        $r = $this->newSimple('INS', 'opd.dinkes@spbe.test', 'Defacement website dinkes.lampungprov.go.id', [], [
            'Laporan insiden' => ['jenis' => 'Defacement', 'kronologi' => 'Halaman depan berubah sejak pukul 06.10 WIB, menampilkan pesan dari peretas.'],
        ]);
        $this->as('sandi@spbe.test', function () use ($r) {
            $s = $this->st($r, 'tanggap');
            $this->e->accept($s);
            $this->e->showCard($s->fresh(), Card::where('title', 'Langkah sementara')->value('id'), 'Matikan sementara virtual host website dan jangan hapus log server. Tim kami sedang menuju lokasi.');
        });

        // 6. Bappeda: pendaftaran PSE, menunggu verifikasi
        $this->newSimple('PSE', 'opd.bappeda@spbe.test', 'Pendaftaran PSE e-Planning Lampung', []);

        // 7. Bappeda: pengembangan aplikasi di masa jeda (fase 1 selesai, OPD belum membuka serah terima) — UB-14
        $r = $this->newApp('opd.bappeda@spbe.test', 'Aplikasi Musrenbang Daring', 1);
        $this->as('verifikasi@spbe.test', fn () => $this->e->verify($this->st($r, 'f1.ver'), [], 'Dokumen lengkap.'));
        $this->as('ids@spbe.test', function () use ($r) {
            $s = $this->st($r, 'telaah_data');
            $this->e->accept($s);
            foreach (RequestItem::where('service_request_id', $r->id)->get() as $item) {
                $this->e->decideItem($item, $s->fresh(), 'approved', 'Data tersedia lewat API.');
            }
            $this->e->complete($s->fresh(), null, 'berhasil', 'Kebutuhan data disetujui.');
        });
        $this->as('verifikasi@spbe.test', fn () => $this->e->consolidate($this->st($r, 'f1.kons'), 'Surat pertimbangan teknis', $this->pdf('pertimbangan-musrenbang.pdf'), null, 'Pembangunan boleh dimulai.'));
    }

    private function newApp(string $email, string $title, int $dataCount): ServiceRequest
    {
        return $this->as($email, function () use ($title, $dataCount) {
            $svc = Service::where('code', 'APP')->first();
            $r = $this->draft($svc, $title);
            $item = PackageItem::where('name', 'Data dari katalog')->first();
            $apps = CatalogApp::whereNotNull('data_description')->inRandomOrder()->limit($dataCount)->get();
            $items = $apps->map(fn ($a) => ['package_item_id' => $item->id, 'stage_key' => 'telaah_data', 'data' => ['catalog_app_id' => $a->id, 'keperluan' => 'Validasi data pegawai/pasien pada aplikasi baru.']])->all();
            $items[] = ['package_item_id' => PackageItem::where('name', 'Usulan data baru')->value('id'), 'stage_key' => 'telaah_data', 'data' => ['nama' => 'Data fasilitas layanan', 'pemilik' => 'Belum diketahui', 'keperluan' => 'Referensi lokasi layanan.']];
            [$responses, $files] = $this->fillSubmission($svc);

            return $this->e->submit($r, $items, $responses, $files);
        });
    }

    private function newSimple(string $code, string $email, string $title, array $itemData, array $extra = []): ServiceRequest
    {
        return $this->as($email, function () use ($code, $title, $itemData, $extra) {
            $svc = Service::where('code', $code)->first();
            $r = $this->draft($svc, $title);
            $items = [];
            if ($itemData) {
                $items[] = ['package_item_id' => PackageItem::where('name', 'Subdomain baru')->value('id'), 'stage_key' => 'dns', 'data' => $itemData];
            }
            [$responses, $files] = $this->fillSubmission($svc, $extra);

            return $this->e->submit($r, $items, $responses, $files);
        });
    }

    private function draft(Service $svc, string $title): ServiceRequest
    {
        $u = Auth::user();

        return ServiceRequest::create([
            'service_id' => $svc->id, 'service_version_id' => $svc->active_version_id, 'opd_id' => $u->opd_id, 'user_id' => $u->id, 'title' => $title,
        ]);
    }

    /** Isi semua kartu pengajuan fase pertama (kartu layanan dan kartu paket) dengan data contoh. */
    private function fillSubmission(Service $svc, array $extra = []): array
    {
        $def = Definition::of($svc->activeVersion);
        $responses = $files = [];
        foreach (ApplyFormPresenter::submissionCards($def, $def->phases()[0]) as $c) {
            foreach ($c['components'] as $comp) {
                if (ComponentRules::isDisplay($comp)) {
                    continue;
                }
                if ($comp['type'] === 'upload') {
                    $files[$c['id']][$comp['key']] = $this->pdf(str($comp['label'])->slug().'.pdf');
                } else {
                    $responses[$c['id']][$comp['key']] = $extra[$c['title']][$comp['key']] ?? $this->sample($comp, 'Contoh isian');
                }
            }
        }

        return [$responses, $files];
    }

    /** Jawaban contoh per jenis komponen. Selalu sah terhadap aturan CardValueRules. */
    private function sample(array $c, string $prefix): mixed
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
            default => "{$prefix}: {$c['label']}",
        };
    }

    /** OPD merespons semua kartu permintaan yang masih terbuka (opsional: hanya milik satu tahap). */
    private function respondOpen(ServiceRequest $r, string $email, ?string $stageKey = null): void
    {
        $this->as($email, function () use ($r, $stageKey) {
            $q = CardInstance::where('service_request_id', $r->id)->where('kind', 'request')->where('status', 'open')
                ->orderByRaw("purpose = 'opening'")->orderBy('id');
            if ($stageKey) {
                $q->whereHas('stage', fn ($s) => $s->where('stage_key', $stageKey));
            }
            foreach ($q->get() as $ci) {
                $vals = $files = [];
                foreach ($ci->components as $c) {
                    if (ComponentRules::isDisplay($c)) {
                        continue;
                    }
                    if ($c['type'] === 'upload') {
                        $files[$c['key']] = $this->pdf(str($c['label'])->slug().'.pdf');
                    } else {
                        $vals[$c['key']] = $this->sample($c, 'Sudah kami siapkan');
                    }
                }
                $this->e->respondCard($ci->fresh(), $vals, $files, Auth::user());
            }
        });
    }

    private function st(ServiceRequest $r, string $key)
    {
        return $this->e->stage($r->fresh(), $key);
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->create($name, 64, 'application/pdf');
    }

    private function as(string $email, callable $fn)
    {
        Auth::login(User::where('email', $email)->firstOrFail());
        try {
            return $fn();
        } finally {
            Auth::logout();
        }
    }
}

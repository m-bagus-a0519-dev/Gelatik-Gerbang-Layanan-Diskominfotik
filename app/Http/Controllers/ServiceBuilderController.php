<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\ServiceVersion;
use App\Support\BuilderPresenter;
use App\Support\DefinitionRules;
use App\Support\ServiceTemplates;
use App\Workflow\DefinitionValidator;
use App\Workflow\Flow\FlowTranslator;
use App\Workflow\Flow\LegacyFlow;
use App\Workflow\PackageSet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Penyusun layanan dinas (admin website). Satu definisi JSON berversi, disusun sebagai gambar alur (definition.flow,
 * diterjemahkan di server). Definisi bentuk lama diubah menjadi gambar saat dibuka atau dibuat drafnya (LegacyFlow);
 * versi terbit di basis data tidak pernah diubah.
 */
class ServiceBuilderController extends Controller
{
    public function index()
    {
        return Inertia::render('Services/Index', [
            'services' => Service::with(['versions', 'activeVersion'])->withCount(['requests',
                'requests as running_count' => fn ($q) => $q->whereNotIn('status', [...ServiceRequest::CLOSED, 'draft']),
                'intakes as waiting_intakes' => fn ($q) => $q->whereNull('service_request_id')->where('status', '!=', 'ditutup'),
            ])->orderBy('name')->get()->map(fn ($s) => [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'icon' => $s->icon, 'category' => $s->category, 'description' => $s->description,
                'is_active' => $s->is_active, 'requests_count' => $s->requests_count,
                'active_version' => $s->activeVersion?->number,
                'phases' => count($s->activeVersion?->definition['phases'] ?? $s->versions->first()?->definition['phases'] ?? []),
                'draft' => $s->versions->firstWhere('status', 'draft')?->only(['id', 'number']),
                'active_id' => $s->active_version_id,
                'allow_letter' => $s->allow_letter, 'bot_mode' => $s->bot_mode,
                'emergency' => (($s->activeVersion ?? $s->versions->first())?->definition['verification_mode'] ?? '') === 'auto',
                'running_count' => $s->running_count, 'waiting_intakes' => $s->waiting_intakes,
            ]),
            'deleted' => Service::onlyTrashed()->withCount('requests')->orderByDesc('deleted_at')->get()
                ->map(fn ($s) => $s->only(['id', 'name', 'requests_count']) + ['deleted_at' => $s->deleted_at->toIso8601String()]),
        ]);
    }

    /** Pindah ke "Layanan terhapus" (docs/28 R1a). Permohonan yang ada tetap berjalan memakai versinya. */
    public function destroy(Service $service)
    {
        DB::transaction(function () use ($service) {
            $service->update(['is_active' => false]); // setelah dipulihkan tetap tersembunyi sampai ditampilkan lagi
            $service->delete();
            Activity::log(null, 'service_deleted', "Layanan dinas {$service->name} dihapus. Permohonan yang ada tetap berjalan.", true);
        });

        return redirect('/penyusun')->with('success', "Layanan {$service->name} dihapus. Bisa dipulihkan dari Layanan terhapus.");
    }

    public function restore(Service $service)
    {
        abort_unless($service->trashed(), 422);
        $service->restore();
        Activity::log(null, 'service_restored', "Layanan dinas {$service->name} dipulihkan, masih disembunyikan dari OPD.", true);

        return redirect('/penyusun')->with('success', "Layanan {$service->name} dipulihkan. ".($service->active_version_id ? 'Tekan Tampilkan agar OPD bisa mengajukan lagi.' : 'Drafnya bisa dilanjutkan.'));
    }

    public function store(Request $request)
    {
        $d = $request->validate(['name' => 'required|string|max:200', 'category' => 'nullable|string|max:60', 'template' => 'nullable|in:A,B,C,D,kosong']);
        $template = $d['template'] ?? null;
        $s = Service::create(['name' => $d['name'], 'category' => $d['category'] ?? null, 'code' => self::codeFor($d['name']), 'is_active' => false]);
        $v = ServiceVersion::create(['service_id' => $s->id, 'number' => 1, 'status' => 'draft', 'definition' => $template ? self::drawn(ServiceTemplates::definition($template)) : FlowTranslator::blank(), 'created_by' => $request->user()->id]);
        Activity::log(null, 'service_created', "Layanan dinas {$s->name} dibuat".($template ? " (templat {$template})." : '.'), true);

        return redirect("/penyusun/{$s->id}/versi/{$v->id}");
    }

    public function edit(Service $service, ServiceVersion $version)
    {
        abort_unless($version->service_id === $service->id, 404);

        $version->definition = LegacyFlow::convert($version->definition, $version->status === 'draft'); // hanya untuk tampilan, tidak disimpan

        return Inertia::render('Services/FlowBuilder', BuilderPresenter::props($service, $version));
    }

    /** Tombol Edit di daftar layanan: lanjutkan draf yang ada, atau buat draf dari versi yang sedang terbit. */
    public function change(Service $service)
    {
        $version = $service->activeVersion ?? $service->versions()->orderByDesc('number')->firstOrFail();

        return $this->draft($service, $version);
    }

    /** Pemeriksaan sebelum terbit untuk definisi yang sedang disunting (satu sumber aturan, dipanggil penyusun). */
    public function check(Request $request, Service $service, ServiceVersion $version)
    {
        abort_unless($version->service_id === $service->id, 404);
        $request->validate(['definition' => 'required|array', 'definition.phases' => 'required_without:definition.flow|array', 'definition.flow' => 'nullable|array']);

        return response()->json(FlowTranslator::run(LegacyFlow::convert($request->input('definition'))));
    }

    public function update(Request $request, Service $service, ServiceVersion $version)
    {
        abort_unless($version->service_id === $service->id, 404);
        abort_if($version->status !== 'draft', 422, 'Versi terbit tidak bisa diubah. Buat draf baru.');
        [$rules, $messages, $names] = DefinitionRules::for($request->input('definition'));
        $d = $request->validate([
            'layout' => 'nullable|array',
            'service.name' => 'required|string|max:200', 'service.description' => 'nullable|string|max:2000', 'service.keywords' => 'nullable|string|max:300',
            'service.estimate_label' => 'nullable|string|max:60',
            'service.category' => 'nullable|string|max:60', 'service.icon' => 'nullable|string|max:40',
        ] + $rules, $messages, $names);
        $service->update($d['service']);
        // Definisi disimpan utuh dari input: validated() hanya memuat kunci yang punya aturan (lihat temuan B-2).
        // Penyusun alur: fase selalu hasil terjemahan server, kiriman "phases" dari peramban diabaikan.
        $version->update(['definition' => self::drawn($request->input('definition')), 'layout' => $d['layout'] ?? null]);

        return back()->with('success', 'Draf tersimpan.');
    }

    public function publish(Request $request, Service $service, ServiceVersion $version)
    {
        abort_unless($version->service_id === $service->id && $version->status === 'draft', 422);
        // Gambar alur diterjemahkan ulang saat terbit agar memakai tugas tim terkini.
        $result = FlowTranslator::run(LegacyFlow::convert($version->definition));
        // Catatan pengubahan sudah dibaca; tidak ikut ke draf berikutnya.
        unset($result['definition']['flow']['notes']);
        $version->definition = $result['definition'];
        $issues = DefinitionValidator::errors($result['issues']);
        if ($issues) {
            return back()->with('error', 'Belum bisa diterbitkan: '.count($issues).' masalah perlu diperbaiki.');
        }
        DB::transaction(function () use ($service, $version) {
            ServiceVersion::where('service_id', $service->id)->where('status', 'published')->update(['status' => 'archived']);
            // Salinan paket saat terbit: perubahan paket berikutnya tidak mengubah layanan yang sedang berjalan (Fitur baris 41).
            $version->update(['status' => 'published', 'published_at' => now(), 'package_snapshot' => PackageSet::take($version->definition)]);
            $service->update(['active_version_id' => $version->id, 'is_active' => true]);
        });
        Activity::log(null, 'service_published', "Layanan dinas {$service->name} versi {$version->number} diterbitkan.", true);

        return back()->with('success', "Versi {$version->number} diterbitkan. Permohonan baru memakai versi ini; permohonan berjalan tetap memakai versinya.");
    }

    /** Definisi siap simpan: selalu berupa gambar alur, dan fase selalu hasil terjemahan server. */
    private static function drawn(array $definition): array
    {
        return FlowTranslator::run(LegacyFlow::convert($definition))['definition'];
    }

    /** Hapus draf yang batal dipakai. Layanan yang belum pernah terbit tetap menyimpan drafnya. */
    public function discard(Service $service, ServiceVersion $version)
    {
        abort_unless($version->service_id === $service->id && $version->status === 'draft' && $service->active_version_id, 422);
        $version->delete();
        Activity::log(null, 'service_draft_deleted', "Draf versi {$version->number} layanan {$service->name} dihapus.", true);

        return redirect('/penyusun')->with('success', 'Draf dihapus. Versi yang sedang terbit tidak berubah.');
    }

    /** Buat draf baru dari versi mana pun. */
    public function draft(Service $service, ServiceVersion $version)
    {
        abort_unless($version->service_id === $service->id, 404);
        $existing = ServiceVersion::where('service_id', $service->id)->where('status', 'draft')->first();
        if ($existing) {
            return redirect("/penyusun/{$service->id}/versi/{$existing->id}")->with('success', 'Melanjutkan draf yang sudah ada.');
        }
        $v = ServiceVersion::create([
            'service_id' => $service->id, 'number' => ServiceVersion::where('service_id', $service->id)->max('number') + 1,
            'status' => 'draft', 'definition' => self::drawn($version->definition), 'layout' => null, 'created_by' => auth()->id(),
        ]);

        return redirect("/penyusun/{$service->id}/versi/{$v->id}")->with('success', "Draf versi {$v->number} dibuat.");
    }

    public function toggle(Service $service)
    {
        abort_unless($service->active_version_id, 422);
        $service->update(['is_active' => ! $service->is_active]);

        return back()->with('success', $service->is_active ? 'Layanan ditampilkan di katalog OPD.' : 'Layanan disembunyikan dari katalog OPD.');
    }

    /** Jalur pengajuan layanan (docs/20 §1). Berlaku langsung, tidak menunggu versi baru diterbitkan. */
    public function channels(Request $request, Service $service)
    {
        if ($request->has('stall_days')) {
            $service->update($request->validate(['stall_days' => 'nullable|integer|between:1,90']));
            $label = $service->stall_days ? "Batas tertahan {$service->stall_days} hari kerja" : 'Batas tertahan mengikuti bawaan portal';
            Activity::log(null, 'service_stall', "{$label} (layanan {$service->name}).", true);

            return back()->with('success', "{$label}.");
        }
        if ($request->has('require_items')) {
            $service->update($request->validate(['require_items' => 'required|boolean']));
            $label = $service->require_items ? 'Pemohon wajib memilih minimal satu kebutuhan' : 'Memilih kebutuhan tidak lagi wajib';
            Activity::log(null, 'service_require_items', "{$label} (layanan {$service->name}).", true);

            return back()->with('success', "{$label}.");
        }
        $d = $request->validate(['allow_letter' => 'required_without:bot_mode|boolean', 'bot_mode' => ['required_without:allow_letter', Rule::in(Service::BOT_MODES)]]);
        $service->update($d);
        $label = isset($d['bot_mode'])
            ? 'Jalur bot: '.['none' => 'tidak lewat bot', 'intake' => 'terima berkas, lalu wajib akun', 'full' => 'bisa sampai selesai'][$d['bot_mode']]
            : 'Jalur surat resmi '.($d['allow_letter'] ? 'dinyalakan' : 'dimatikan');
        Activity::log(null, 'service_channels', "{$label} (layanan {$service->name}).", true);

        return back()->with('success', "{$label}. Permohonan yang sudah masuk tetap berjalan.");
    }

    public function export(Service $service, ServiceVersion $version)
    {
        $json = ['format' => 'portal-spbe/layanan-dinas', 'format_version' => 1, 'service' => $service->only(['code', 'name', 'description', 'keywords', 'category', 'icon'])] + $version->definition;

        return response()->streamDownload(fn () => print (json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            Str::slug($service->name)."-v{$version->number}.json", ['Content-Type' => 'application/json']);
    }

    /** Impor definisi (mis. hasil rancangan AI) ke draf. */
    public function import(Request $request, Service $service, ServiceVersion $version)
    {
        abort_if($version->status !== 'draft', 422);
        $request->validate(['file' => 'required|file|max:512']);
        $data = json_decode(file_get_contents($request->file('file')->getRealPath()), true);
        if (! is_array($data) || (empty($data['phases']) && ! FlowTranslator::isFlow($data))) {
            return back()->with('error', 'Berkas bukan definisi layanan dinas yang valid.');
        }
        $definition = self::drawn(FlowTranslator::isFlow($data) ? ['flow' => $data['flow']] : ['verification_mode' => $data['verification_mode'] ?? 'manual', 'phases' => $data['phases']]);
        $version->update(['definition' => $definition, 'layout' => null]);

        return back()->with('success', 'Definisi diimpor ke draf. Periksa daftar masalah sebelum menerbitkan.');
    }

    /** Kode layanan dari huruf awal nama (dipakai juga tes); lihat ServiceTemplates::codeFor. */
    public static function codeFor(string $name): string
    {
        return ServiceTemplates::codeFor($name);
    }
}

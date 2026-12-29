<?php

namespace App\Integration;

use App\Models\ApiKey;
use App\Models\CardInstance;
use App\Models\CatalogApp;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\OfficerNames;
use App\Workflow\ComponentRules;
use App\Workflow\ServiceCards;

/**
 * Isi permohonan untuk pihak luar, menurut tingkat izin (docs/21 §3): 4 = ringkasan, 5 = isian, kontak, riwayat,
 * 6 = berkas, hasil, dan data rahasia. Catatan internal, teguran, dan nama petugas tidak pernah ikut di tingkat mana pun.
 */
final class RequestContent
{
    public const WITH = ['service', 'opd', 'user', 'phases', 'stages.team', 'version'];

    public static function summary(ServiceRequest $r): array
    {
        return [
            'id' => $r->id, 'tiket' => $r->ticket_no, 'judul' => $r->title,
            'layanan' => ['kode' => $r->service->code, 'nama' => $r->service->name], 'opd' => $r->opd->name,
            'status' => $r->status, 'status_label' => $r->statusLabel(), 'jalur' => ServiceRequest::CHANNELS[$r->channel] ?? $r->channel,
            'kemajuan_persen' => $r->progress(),
            'langkah_aktif' => $r->stages->filter->isActive()->map(fn ($s) => ['nama' => $s->name, 'tim' => $s->team->name, 'status' => $s->status])->values()->all(),
            'diajukan' => $r->submitted_at?->toIso8601String(), 'diperbarui' => $r->updated_at?->toIso8601String(), 'selesai' => $r->completed_at?->toIso8601String(),
        ];
    }

    /** $as = akun yang diwakili agen: data rahasia hanya terbuka bila akun itu juga berhak di web. */
    public static function detail(ServiceRequest $r, int $level, ?User $as = null): array
    {
        $r->loadMissing([...self::WITH, 'cards.attachments', 'cards.stage', 'items.packageItem', 'activities.user', 'results']);
        $catalog = CatalogApp::whereIn('id', $r->items->pluck('data.catalog_app_id')->filter())->pluck('name', 'id');

        return self::summary($r) + [
            'pemohon' => ['nama' => $r->applicantName(), 'email' => $r->user?->email ?? $r->contact_email, 'hp' => $r->user?->phone ?? $r->contact_phone],
            'formulir' => $r->cards->map(fn (CardInstance $c) => [
                'judul' => $c->title, 'langkah' => $c->stage?->name, 'status' => $c->status, 'pesan' => $c->message,
                'isian' => collect($c->components ?? [])->reject(fn ($x) => ComponentRules::isDisplay($x))->map(fn ($x) => self::field($x, $c, $r, $level, $as))->values()->all(),
            ])->values()->all(),
            'kebutuhan' => $r->items->map(fn ($i) => ['nama' => $i->packageItem->name, 'keputusan' => $i->decision,
                'isian' => collect($i->packageItem->fields ?? [])->map(fn ($f) => ['label' => $f['label'],
                    'nilai' => $f['type'] === 'catalog' ? ($catalog[$i->data[$f['key']] ?? 0] ?? null) : ($i->data[$f['key']] ?? null)])->all()])->values()->all(),
            'riwayat' => $r->activities->where('internal', false)->map(fn ($a) => ['waktu' => $a->created_at->toIso8601String(),
                'keterangan' => OfficerNames::description($a), 'oleh' => OfficerNames::forOpd($a->user)])->values()->all(),
            'hasil' => self::results($r, $level),
        ];
    }

    public static function results(ServiceRequest $r, int $level): array
    {
        return $r->results->whereNull('replaced_by')->map(fn ($x) => ['id' => $x->id, 'judul' => $x->title, 'dikirim' => $x->created_at->toIso8601String()]
            + ($level >= 6 ? ['berkas' => $x->path ? $x->original_name : null, 'tautan' => $x->link, 'catatan' => $x->message,
                // Lampiran resmi dari tim; bisa menjadi satu-satunya isi hasil (docs/28 N3).
                'lampiran' => $r->outputs->where('result_id', $x->id)->where('official', true)
                    ->map(fn ($o) => ['id' => $o->id, 'nama' => $o->label, 'berkas' => $o->path ? $o->original_name : null, 'tautan' => $o->link])->values()->all()] : []))->values()->all();
    }

    private static function field(array $x, CardInstance $c, ServiceRequest $r, int $level, ?User $as): array
    {
        $out = ['label' => $x['label'], 'jenis' => $x['type']];
        if (! empty($x['secret'])) {
            $reason = match (true) {
                $level < 6 => 'Data rahasia butuh izin tingkat 6.',
                ServiceCards::secretExpired($x, $r) => 'Data rahasia sudah ditutup karena tim penerimanya selesai.',
                $as !== null && ! ServiceCards::canSeeSecret($as, $x, $r) => 'Akun ini tidak berhak membaca data rahasia.',
                default => null,
            };
            if ($reason) {
                return $out + ['nilai' => null, 'tertutup' => $reason];
            }
        }
        if ($x['type'] === 'upload') {
            $a = $c->attachments->firstWhere('component_key', $x['key']);

            return $out + ['berkas' => $a ? ['id' => $a->id, 'nama' => $a->original_name, 'ukuran' => $a->size] : null];
        }

        return $out + ['nilai' => $c->responses[$x['key']] ?? null];
    }

    /** Penjelasan singkat jangkauan kunci untuk layar admin website. */
    public static function reach(ApiKey $k): string
    {
        return match (true) {
            $k->level >= 6 => 'Semua permohonan, termasuk isi, berkas, dan data rahasia',
            $k->level === 5 => 'Semua permohonan, termasuk isinya',
            $k->level === 4 => 'Ringkasan semua permohonan, tanpa isian',
            $k->level >= 2 => 'Hanya kirimannya sendiri',
            default => 'Hanya daftar layanan dan formulir',
        };
    }
}

<?php

namespace App\Workflow\Actions;

use App\Models\RequestStage;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/**
 * Menyimpan draf formulir hasil kerja (catatan, pesan, tautan) tahap atau bagian agar bisa dilanjutkan nanti atau oleh rekan.
 * Berkas tidak ikut draf. Draf tidak mengubah status apa pun dan hilang saat tahap atau bagian selesai.
 */
class SaveDraft
{
    public function __construct(private StageGuard $guard) {}

    /** @param  array{note?: ?string, info_status?: ?string, info_message?: ?string, links?: array<string, ?string>, texts?: array<string, ?string>}  $data */
    public function handle(RequestStage $s, ?string $partKey, array $data): void
    {
        DB::transaction(function () use ($s, $partKey, $data) {
            $this->guard->lock($s);
            $this->guard->type($s, 'team');
            $this->guard->started($s, 'Mulai kerjakan langkah ini lebih dulu.');
            $draft = ['note' => $data['note'] ?? null, 'info_status' => $data['info_status'] ?? null, 'info_message' => $data['info_message'] ?? null,
                'links' => array_filter($data['links'] ?? []), 'texts' => array_filter($data['texts'] ?? []), 'saved_by' => auth()->user()?->name, 'saved_at' => now()->toIso8601String()];
            if ($partKey === null) {
                if ($s->hasParts()) {
                    $this->guard->fail('stage', 'Tugas ini dibagi ke sub-tim; simpan draf pada bagiannya.');
                }
                $s->update(['draft' => $draft]);

                return;
            }
            $part = $s->parts()->where('part_key', $partKey)->lockForUpdate()->first() ?? $this->guard->fail('part', 'Bagian tidak dikenal.');
            if (! $part->isPending()) {
                $this->guard->fail('part', 'Bagian ini sudah diselesaikan atau dilewati.');
            }
            $part->update(['draft' => $draft]);
        });
    }
}

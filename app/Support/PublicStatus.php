<?php

namespace App\Support;

use App\Models\Result;
use App\Models\ServiceRequest;
use Illuminate\Support\Collection;

/**
 * Isi halaman tautan status: nomor tiket, layanan, posisi langkah, lalu hasil dan pesan Tim Verifikasi.
 * Tidak pernah memuat judul, isian, berkas pemohon, catatan internal, atau nama petugas.
 */
final class PublicStatus
{
    private const STEP_LABELS = [
        'waiting' => 'Belum dimulai', 'ready' => 'Menunggu giliran', 'in_progress' => 'Sedang dikerjakan', 'review' => 'Sedang dikerjakan',
        'waiting_opd' => 'Menunggu data dari Anda', 'stopped' => 'Dihentikan',
    ];

    public static function data(ServiceRequest $r): array
    {
        $r->loadMissing(['service', 'phases', 'stages.team', 'outputs']);
        $results = self::results($r);
        [$heading, $text] = self::headline($r, $results);

        return [
            'ticket' => $r->ticket_no, 'service' => $r->service->name, 'heading' => $heading, 'text' => $text,
            'results' => $results->map(fn (Result $x) => [
                'id' => $x->id, 'title' => $x->title, 'message' => $x->message, 'file' => $x->path ? $x->original_name : null, 'link' => $x->link,
                'attachments' => $r->outputs->where('result_id', $x->id)->where('official', true)
                    ->map(fn ($o) => ['id' => $o->id, 'label' => $o->label, 'file' => $o->path ? $o->original_name : null, 'link' => $o->link])->values()->all(),
            ])->all(),
            'phases' => $r->phases->map(fn ($p) => [
                'name' => $p->name, 'steps' => self::steps($r, $p->phase_key, $p->status),
            ])->all(),
            'many_phases' => $r->phases->count() > 1,
            'submitted_at' => $r->submitted_at?->timezone('Asia/Jakarta'),
        ];
    }

    /** Hasil terbaru saja; yang sudah diterbitkan ulang tidak ditawarkan lagi. */
    public static function results(ServiceRequest $r): Collection
    {
        return $r->results()->whereNull('replaced_by')->get();
    }

    private static function steps(ServiceRequest $r, string $phase, string $status): array
    {
        return $r->stages->where('phase_key', $phase)->where('status', '!=', 'skipped')
            ->sortBy(fn ($s) => $s->type === 'consolidation' ? 1 : 0)
            ->map(fn ($s) => [
                'name' => match ($s->type) {
                    'verification' => 'Pemeriksaan berkas', 'consolidation' => 'Hasil akhir', default => $s->name
                },
                'team' => $s->type === 'team' ? $s->team->name : null,
                'state' => match ($s->status) {
                    'done' => 'done', 'waiting' => 'todo', 'ready' => $s->type === 'verification' ? 'now' : 'todo', 'stopped' => 'stopped', 'waiting_opd' => 'wait', default => 'now'
                },
                'label' => match (true) {
                    $s->status === 'done' => $s->completed_at?->timezone('Asia/Jakarta')->translatedFormat('j M Y'),
                    // Judul halaman berbunyi "Berkas sedang diperiksa" sejak permohonan masuk, jadi langkahnya mengikuti.
                    $s->type === 'verification' && in_array($s->status, ['ready', 'in_progress'], true) => 'Sedang diperiksa',
                    default => self::STEP_LABELS[$s->status] ?? '',
                },
            ])->values()->all();
    }

    private static function headline(ServiceRequest $r, Collection $results): array
    {
        $contact = 'Hubungi Tim Verifikasi untuk penjelasannya.';

        return match (true) {
            $r->status === 'ditolak' => ['Permohonan ditolak', $contact],
            $r->status === 'dibatalkan' => ['Permohonan dibatalkan', $contact],
            $r->status === 'selesai' => [$results->isNotEmpty() ? 'Hasil Anda sudah tersedia' : 'Permohonan selesai', null],
            $r->status === 'tidak_dilanjutkan' => ['Permohonan ditutup', 'Hasil yang sudah dikirim tetap berlaku.'],
            $r->status === 'perbaikan' => ['Berkas perlu diperbaiki', 'Tim Verifikasi akan menghubungi Anda.'],
            $r->status === 'jeda' => ['Menunggu Anda melanjutkan', 'Tim Verifikasi akan menghubungi Anda untuk bagian berikutnya.'],
            $r->stages->contains('status', 'waiting_opd') => ['Menunggu data dari Anda', 'Tim Verifikasi akan menghubungi Anda.'],
            $r->status === 'verifikasi' => ['Berkas sedang diperiksa', 'Simpan tautan ini. Hasilnya nanti muncul di halaman yang sama.'],
            default => ['Permohonan sedang dikerjakan', 'Simpan tautan ini. Hasilnya nanti muncul di halaman yang sama.'],
        };
    }
}

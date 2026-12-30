<?php

namespace App\Workflow;

use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Support\OpdAccounts;
use App\Notifications\PortalNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Mengirim notifikasi ke anggota tim atau operator OPD sebuah permohonan. Pelaku tindakan tidak diberi tahu.
 * Isi di portal diawali judul permohonan, supaya penerima tidak perlu menghafal nomor.
 * $title ikut dikirim ke perangkat dan email, jadi hanya boleh kalimat tetap; bila memuat teks buatan orang, isi $push.
 * $important = boleh dikirim lewat email bila penerima tidak punya perangkat aktif.
 */
class Notifier
{
    public static function team(int $teamId, ServiceRequest $r, string $title, string $body, string $tone = 'info', bool $important = false, ?string $push = null): void
    {
        // Anggota aktif unit itu; bila belum ada anggota, koordinator tim atau tim induknya agar kabar tidak hilang.
        $team = Team::find($teamId);
        $users = $team?->workers()->get() ?? collect();
        if ($users->isEmpty() && $team) {
            $users = User::where('is_active', true)->whereHas('memberships', fn ($m) => $m->where('role', 'koordinator')
                ->whereIn('team_id', array_filter([$team->id, $team->parent_id])))->get();
        }
        self::send($users, $r, $title, $body, $tone, $important, $push);
    }

    public static function opd(ServiceRequest $r, string $title, string $body, string $tone = 'info', bool $important = false, ?string $push = null): void
    {
        self::send(OpdAccounts::recipients($r)->get(), $r, $title, $body, $tone, $important, $push);
        // Pemohon tanpa akun diwakili Tim Verifikasi, supaya permohonan tidak macet tanpa ada yang tahu (docs/20 §3).
        if ($r->user_id === null) {
            self::team(Team::verification()->id, $r, $title, "Sampaikan ke {$r->applicantName()}: {$body}", $tone, $important, $push);
        }
    }

    public static function users($users, ServiceRequest $r, string $title, string $body, string $tone = 'info', bool $important = false, ?string $push = null): void
    {
        self::send($users, $r, $title, $body, $tone, $important, $push);
    }

    private static function send($users, ServiceRequest $r, string $title, string $body, string $tone, bool $important, ?string $push): void
    {
        $users = collect($users)->reject(fn ($u) => $u->id === auth()->id());
        if ($users->isEmpty()) {
            return;
        }
        Notification::send($users, new PortalNotification("{$r->ticket_no} · {$title}", "{$r->title}: {$body}", "/permohonan/{$r->id}", $tone,
            $push ?? $title, "{$r->ticket_no} · {$r->service->name}", $important));
    }
}

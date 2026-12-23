<?php

namespace Modules\Api\Support;

use App\Integration\Intakes;
use App\Models\ApiKey;
use App\Models\Intake;
use App\Models\ServiceRequest;
use App\Support\RequestLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Api\Models\Webhook;
use Throwable;

/**
 * Kabar ke bot: hanya kejadian, nomor tiket, kontak chat, pesan untuk pemohon, dan tautan (docs/21 §5). Dikirim setelah
 * respons selesai, ditandatangani HMAC, dan dicoba ulang; bila tetap gagal, Tim Verifikasi dikabari.
 */
final class Webhooks
{
    /** Jeda sebelum percobaan berikutnya, dalam menit. Setelah yang terakhir, berhenti. */
    private const BACKOFF = [1, 5, 15, 60];

    /** Permohonan berakun tidak membawa catatan tim: pemohonnya membaca sendiri setelah login. */
    public static function request(ServiceRequest $r, string $event, string $message): void
    {
        $key = $r->api_key_id ? $r->apiKey : null;
        if (! $key) {
            return;
        }
        $account = $r->user_id !== null;
        self::queue($key, $event, [
            'tiket' => $r->ticket_no, 'contact_ref' => $r->contact_ref, 'external_ref' => $r->external_ref,
            'pesan' => $account ? "Ada kabar baru untuk permohonan {$r->ticket_no}. Login ke portal untuk melihatnya." : $message,
            'tautan' => self::link($r), 'perlu_login' => $account,
        ], $r->id);
    }

    public static function intake(Intake $i, string $event, string $message): void
    {
        if ($i->key) {
            self::queue($i->key, $event, ['tiket' => $i->ticket_no, 'contact_ref' => $i->contact_ref, 'external_ref' => $i->external_ref,
                'pesan' => $message, 'tautan' => url($i->user_id ? Intakes::formUrl($i) : BotReply::accountUrl()), 'perlu_login' => true]);
        }
    }

    /** Tautan status untuk pemohon tanpa akun; halaman permohonan (meminta login) untuk yang berakun. */
    public static function link(ServiceRequest $r): ?string
    {
        if ($r->user_id !== null) {
            return url("/permohonan/{$r->id}");
        }
        $l = $r->link()->first();

        return $l && ! $l->revoked_at ? RequestLinks::url($l) : null;
    }

    public static function queue(ApiKey $key, string $event, array $data, ?int $requestId = null): void
    {
        if (! $key->webhook_url || $key->blockedReason()) {
            return;
        }
        $id = (string) Str::uuid();
        Webhook::create(['event_id' => $id, 'api_key_id' => $key->id, 'service_request_id' => $requestId, 'event' => $event, 'next_attempt_at' => now(),
            'payload' => ['id' => $id, 'kejadian' => $event, 'waktu' => now()->toIso8601String()] + $data]);
        DB::afterCommit(fn () => self::later());
    }

    /** Kirim setelah respons ke pengguna selesai, supaya bot yang lambat tidak menahan layar petugas. */
    public static function later(): void
    {
        defer(fn () => self::flush(), 'webhook-api')->always();
    }

    /** Kirim semua kabar yang sudah waktunya. @return int jumlah yang terkirim */
    public static function flush(): int
    {
        $sent = 0;
        foreach (Webhook::whereNotNull('next_attempt_at')->where('next_attempt_at', '<=', now())->orderBy('id')->limit(20)->pluck('id') as $id) {
            // Ambil giliran dulu, supaya jadwal dan permintaan lain tidak mengirim kabar yang sama.
            $mine = Webhook::whereKey($id)->where('next_attempt_at', '<=', now())->update(['next_attempt_at' => now()->addMinutes(2)]);
            if ($mine && self::deliver(Webhook::with('key')->find($id))) {
                $sent++;
            }
        }

        return $sent;
    }

    private static function deliver(Webhook $w): bool
    {
        $key = $w->key;
        if (! $key->webhook_url || $key->blockedReason()) {
            $w->update(['next_attempt_at' => null, 'failed_at' => now(), 'error' => 'Kunci tidak aktif atau webhook dikosongkan.']);

            return false;
        }
        $error = self::post($key, $w->payload);
        if ($error === null) {
            $w->update(['attempts' => $w->attempts + 1, 'delivered_at' => now(), 'next_attempt_at' => null, 'error' => null]);
            $key->update(['webhook_error' => null, 'webhook_failed_at' => null]);

            return true;
        }
        $wait = self::BACKOFF[$w->attempts] ?? null;
        $w->update(['attempts' => $w->attempts + 1, 'error' => $error, 'next_attempt_at' => $wait ? now()->addMinutes($wait) : null, 'failed_at' => $wait ? null : now()]);
        $key->update(['webhook_error' => $error, 'webhook_failed_at' => now()]);
        if (! $wait) {
            Intakes::notifyTeam('Kabar ke bot gagal terkirim', "{$w->payload['tiket']}: {$key->name} tidak menerima kabar. Hubungi pemohon langsung. Pesannya: {$w->payload['pesan']}",
                $w->service_request_id ? "/permohonan/{$w->service_request_id}" : '/titipan', 'warning');
        }

        return false;
    }

    /** @return ?string pesan galat, atau null bila diterima (2xx) */
    public static function post(ApiKey $key, array $payload): ?string
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $time = (string) now()->timestamp;
        try {
            $res = Http::timeout(6)->connectTimeout(4)->withoutRedirecting()->withHeaders([
                'X-Portal-Timestamp' => $time,
                'X-Portal-Signature' => 'sha256='.hash_hmac('sha256', "{$time}.{$body}", (string) $key->webhook_secret),
            ])->withBody($body, 'application/json')->post($key->webhook_url);

            return $res->successful() ? null : "Server bot menjawab HTTP {$res->status()}.";
        } catch (Throwable $e) {
            return 'Tidak tersambung: '.Str::limit($e->getMessage(), 200);
        }
    }
}

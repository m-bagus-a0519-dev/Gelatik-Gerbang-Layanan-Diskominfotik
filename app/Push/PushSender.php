<?php

namespace App\Push;

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\PortalMail;
use App\Support\Branding;
use App\Support\MailSettings;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mengirim kabar ke semua perangkat satu pengguna. Yang tidak punya perangkat aktif mendapat email, hanya untuk kejadian
 * penting dan bila superadmin menyalakannya (docs/14 §4). Isinya hanya jenis kejadian, nomor tiket, dan nama layanan.
 */
final class PushSender
{
    /** @var list<array{user: int, title: string, body: string, url: string, important: bool}> */
    private static array $jobs = [];

    public static function queue(array $job): void
    {
        self::$jobs[] = $job;
        defer(fn () => self::flush(), 'notifikasi-perangkat')->always();
    }

    public static function flush(): void
    {
        [$jobs, self::$jobs] = [self::$jobs, []];
        $users = User::whereIn('id', array_column($jobs, 'user'))->where('is_active', true)->get()->keyBy('id');
        $subs = PushSubscription::whereIn('user_id', $users->keys())->get()
            ->filter(fn (PushSubscription $s) => $s->platform === 'web' ? PushSettings::enabled() : Fcm::ready())->groupBy('user_id');
        $sends = [];
        foreach ($jobs as $job) {
            if (! $user = $users->get($job['user'])) {
                continue;
            }
            if ($subs->has($user->id)) {
                $payload = ['title' => $job['title'], 'body' => $job['body'], 'url' => $job['url'], 'badge' => $user->unreadNotifications()->count()];
                foreach ($subs[$user->id] as $s) {
                    $sends[] = [$s, $payload];
                }
            } elseif ($job['important'] && PushSettings::emailFallback()) {
                self::email($user, $job);
            }
        }
        foreach (array_chunk($sends, 20) as $chunk) {
            self::deliver($chunk);
        }
    }

    /** @param list<array{0: PushSubscription, 1: array}> $chunk */
    private static function deliver(array $chunk): void
    {
        $requests = array_filter(array_map(fn ($c) => self::prepare(...$c), $chunk));
        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(fn ($r, $i) => isset($r['raw'])
                ? $pool->as((string) $i)->timeout(10)->withHeaders($r['headers'])->withBody($r['raw'], 'application/octet-stream')->post($r['url'])
                : $pool->as((string) $i)->timeout(10)->withToken($r['token'])->post($r['url'], $r['body']), $requests, array_keys($requests)));
        } catch (Throwable $e) {
            Log::warning('Notifikasi perangkat gagal dikirim: '.$e->getMessage());

            return;
        }
        foreach ($responses as $i => $res) {
            $sub = $chunk[(int) $i][0];
            $status = $res instanceof Response ? $res->status() : 0;
            // 404/410: langganan sudah tidak berlaku (aplikasi dihapus atau izin dicabut).
            if (in_array($status, [404, 410], true)) {
                $sub->delete();
            } elseif ($status >= 200 && $status < 300) {
                $sub->update(['last_used_at' => now()]);
            } else {
                Log::warning("Notifikasi perangkat ditolak ({$sub->platform}, status {$status}).");
            }
        }
    }

    private static function prepare(PushSubscription $s, array $payload): ?array
    {
        try {
            if ($s->platform !== 'web') {
                return Fcm::request($s, $payload);
            }
            $r = WebPush::request($s, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) PushSettings::publicKey(), (string) PushSettings::privateKey(), self::subject());

            return ['url' => $s->endpoint, 'headers' => $r['headers'], 'raw' => $r['body']];
        } catch (Throwable $e) {
            Log::warning('Langganan notifikasi tidak bisa dipakai: '.$e->getMessage());
            $s->delete();

            return null;
        }
    }

    private static function email(User $user, array $job): void
    {
        if ($user->opd_id !== null && $user->email_verified_at === null) {
            return;
        }
        $base = rtrim(app()->isProduction() ? (string) config('app.url') : url('/'), '/');
        try {
            $user->notifyNow(new PortalMail($job['title'], ["Halo {$user->name},", "{$job['title']}: {$job['body']}."], 'Buka di portal', $base.$job['url'],
                'Nyalakan notifikasi di '.Branding::get('name').' bila Anda tidak ingin menerima email ini.'));
        } catch (Throwable $e) {
            Log::warning('Email cadangan gagal dikirim: '.$e->getMessage());
        }
    }

    /** Kontak pengelola yang disyaratkan penyedia push. */
    private static function subject(): string
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') ? $url : 'mailto:'.MailSettings::from()[0];
    }
}

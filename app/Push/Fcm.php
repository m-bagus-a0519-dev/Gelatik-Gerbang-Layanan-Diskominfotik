<?php

namespace App\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Notifikasi untuk aplikasi Android/iOS lewat Firebase (docs/15 §3.4). Mati bila FCM_CREDENTIALS belum diisi dengan
 * alamat berkas akun layanan. Kelas ini hanya menyusun permintaan; pengirimannya di PushSender.
 */
final class Fcm
{
    public static function ready(): bool
    {
        return self::account() !== null;
    }

    /** @return array{url: string, token: string, body: array}|null */
    public static function request(PushSubscription $s, array $payload): ?array
    {
        $account = self::account();
        $token = $account ? self::accessToken($account) : null;

        return $token ? ['url' => "https://fcm.googleapis.com/v1/projects/{$account['project_id']}/messages:send", 'token' => $token, 'body' => ['message' => [
            'token' => $s->endpoint,
            'notification' => ['title' => $payload['title'], 'body' => $payload['body']],
            'data' => ['url' => $payload['url']],
            'apns' => ['payload' => ['aps' => ['badge' => $payload['badge'], 'sound' => 'default']]],
        ]]] : null;
    }

    private static function account(): ?array
    {
        $path = config('portal.fcm_credentials');
        $data = $path && is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return isset($data['project_id'], $data['client_email'], $data['private_key']) ? $data : null;
    }

    private static function accessToken(array $a): ?string
    {
        if ($hit = Cache::get('fcm_token')) {
            return $hit;
        }
        $claims = ['iss' => $a['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => time(), 'exp' => time() + 3600];
        $body = WebPush::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.WebPush::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));
        try {
            openssl_sign($body, $sig, $a['private_key'], OPENSSL_ALGO_SHA256);
            $token = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $body.'.'.WebPush::b64($sig)])->json('access_token');
        } catch (Throwable $e) {
            report($e);

            return null;
        }
        if ($token) {
            Cache::put('fcm_token', $token, now()->addMinutes(50));
        }

        return $token;
    }
}

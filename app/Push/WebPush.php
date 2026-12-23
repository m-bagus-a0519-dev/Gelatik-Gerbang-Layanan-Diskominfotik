<?php

namespace App\Push;

use App\Models\PushSubscription;
use RuntimeException;

/**
 * Web Push tanpa paket tambahan: enkripsi isi (RFC 8291, aes128gcm) dan tanda tangan VAPID (RFC 8292) dengan ekstensi
 * openssl bawaan PHP. Kelas ini hanya menyusun permintaan; pengirimannya di PushSender.
 */
final class WebPush
{
    private const SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** @return array{0: string, 1: string} kunci publik (base64url) dan kunci privat (PEM) */
    public static function generateKeys(): array
    {
        [$private, $public] = self::keyPair();

        return [self::b64($public), $private];
    }

    /** @return array{headers: array<string, string>, body: string} */
    public static function request(PushSubscription $s, string $payload, string $publicKey, string $privateKey, string $subject): array
    {
        $u = parse_url($s->endpoint);

        return [
            'headers' => [
                'Authorization' => 'vapid t='.self::jwt("{$u['scheme']}://{$u['host']}", $subject, $privateKey).', k='.$publicKey,
                'Content-Encoding' => 'aes128gcm', 'Content-Type' => 'application/octet-stream', 'TTL' => '86400', 'Urgency' => 'high',
            ],
            'body' => self::encrypt($payload, self::unb64((string) $s->p256dh), self::unb64((string) $s->auth)),
        ];
    }

    /** @param array{0: string, 1: string}|null $pair kunci sementara [PEM privat, publik mentah]; diisi hanya oleh tes */
    public static function encrypt(string $payload, string $userPublic, string $auth, ?array $pair = null, ?string $salt = null): string
    {
        if (strlen($userPublic) !== 65 || strlen($auth) < 16) {
            throw new RuntimeException('Kunci langganan tidak sah.');
        }
        [$private, $public] = $pair ?? self::keyPair();
        $salt ??= random_bytes(16);
        $secret = openssl_pkey_derive(self::publicPem($userPublic), $private, 32);
        if ($secret === false) {
            throw new RuntimeException('Kunci langganan tidak sah.');
        }
        $ikm = hash_hkdf('sha256', str_pad($secret, 32, "\0", STR_PAD_LEFT), 32, "WebPush: info\0".$userPublic.$public, $auth);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', 4096).chr(65).$public.$cipher.$tag;
    }

    private static function jwt(string $audience, string $subject, string $privateKey): string
    {
        $body = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'
            .self::b64(json_encode(['aud' => $audience, 'exp' => time() + 43200, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($body, $der, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Kunci notifikasi tidak bisa dipakai.');
        }

        return $body.'.'.self::b64(self::rawSignature($der));
    }

    /** Tanda tangan openssl (DER) menjadi r|s 64 byte seperti yang diminta JWT. */
    public static function rawSignature(string $der): string
    {
        $at = 2;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$at + 1]);
            $out .= str_pad(ltrim(substr($der, $at + 2, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $len;
        }

        return $out;
    }

    public static function publicPem(string $raw): string
    {
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::SPKI).$raw), 64, "\n").'-----END PUBLIC KEY-----';
    }

    /** @return array{0: string, 1: string} privat (PEM) dan publik (65 byte mentah) */
    private static function keyPair(): array
    {
        $config = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'private_key_bits' => 384, 'config' => base_path('config/php/openssl.cnf')];
        $key = openssl_pkey_new($config);
        if (! $key || ! openssl_pkey_export($key, $pem, null, $config)) {
            throw new RuntimeException('Kunci notifikasi gagal dibuat: '.openssl_error_string());
        }
        $ec = openssl_pkey_get_details($key)['ec'];

        return [$pem, "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)];
    }

    public static function b64(string $v): string
    {
        return rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
    }

    public static function unb64(string $v): string
    {
        return (string) base64_decode(strtr($v, '-_', '+/'));
    }
}

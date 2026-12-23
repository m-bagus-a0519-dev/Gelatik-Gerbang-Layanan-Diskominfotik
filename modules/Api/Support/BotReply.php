<?php

namespace Modules\Api\Support;

use App\Models\FeatureSwitch;
use App\Models\Intake;
use App\Models\ServiceRequest;
use App\Support\PublicStatus;

/** Jawaban untuk bot tentang kirimannya sendiri: status, langkah, permintaan data, dan pesan siap kirim (tingkat 2–3). */
final class BotReply
{
    public static function accountUrl(): string
    {
        return FeatureSwitch::enabled('pendaftaran_mandiri') ? '/daftar' : '/login';
    }

    public static function intakeMessage(Intake $i): string
    {
        $account = FeatureSwitch::enabled('pendaftaran_mandiri')
            ? 'Silakan daftar akun OPD, lalu hubungi Tim Verifikasi.'
            : 'Hubungi Tim Verifikasi untuk dibuatkan akun OPD.';

        return "Berkas Anda sudah kami terima ({$i->ticket_no}). Layanan ini membutuhkan akun untuk dilanjutkan. {$account} Berkasnya tidak perlu dikirim ulang.";
    }

    public static function intake(Intake $i): array
    {
        $message = match (true) {
            $i->status === 'ditutup' => "Titipan {$i->ticket_no} ditutup. ".($i->close_reason ?? ''),
            $i->user_id !== null => "Berkas {$i->ticket_no} sudah terhubung ke akun Anda. Login ke portal, periksa isinya, lalu kirim.",
            default => self::intakeMessage($i),
        };

        return ['jenis' => 'titipan', 'tiket' => $i->ticket_no, 'external_ref' => $i->external_ref, 'status' => $i->status, 'status_label' => Intake::STATUS[$i->status],
            'pesan' => trim($message), 'tautan' => url($i->user_id ? \App\Integration\Intakes::formUrl($i) : self::accountUrl()), 'perlu_login' => true];
    }

    public static function request(ServiceRequest $r): array
    {
        $account = $r->user_id !== null;
        $base = ['jenis' => 'permohonan', 'tiket' => $r->ticket_no, 'external_ref' => $r->external_ref, 'status' => $r->status, 'status_label' => $r->statusLabel(),
            'tautan' => Webhooks::link($r), 'perlu_login' => $account];
        if ($account) {
            return $base + ['pesan' => "Permohonan {$r->ticket_no}: {$r->statusLabel()}. Login ke portal untuk rinciannya."];
        }
        $d = PublicStatus::data($r);

        return $base + [
            'pesan' => trim("{$d['heading']}. {$d['text']}"),
            'langkah' => collect($d['phases'])->flatMap(fn ($p) => array_map(fn ($s) => ['nama' => $s['name'], 'tim' => $s['team'], 'keterangan' => $s['label']], $p['steps']))->all(),
            // Pertanyaan yang bisa dijawab lewat bot; kartu pembuka bagian berikutnya termasuk di sini.
            'perlu_jawaban' => $r->cards()->where('kind', 'request')->where('status', 'open')->get()->map(fn ($c) => [
                'kartu_id' => $c->id, 'judul' => $c->title, 'keterangan' => $c->description, 'pesan' => $c->message, 'isian' => BotForm::fields($c->components ?? []),
            ])->all(),
            'hasil' => array_map(fn ($x) => ['judul' => $x['title'], 'pesan' => $x['message']], $d['results']),
        ];
    }
}

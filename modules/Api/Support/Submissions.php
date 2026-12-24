<?php

namespace Modules\Api\Support;

use App\Integration\Intakes;
use App\Models\ApiKey;
use App\Models\Intake;
use App\Models\ServiceRequest;
use App\Support\RequestLinks;
use App\Workflow\TicketNumber;
use App\Workflow\WorkflowEngine;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Api\Http\Requests\BotSubmission;

/**
 * Menyimpan kiriman bot: layanan "sampai selesai" menjadi permohonan lewat WorkflowEngine, layanan "butuh akun" menjadi
 * titipan. external_ref yang sama dari kunci yang sama selalu mengembalikan kiriman pertama.
 */
final class Submissions
{
    /** @return array{0: ServiceRequest|Intake, 1: bool} kiriman dan apakah baru dibuat */
    public static function store(BotSubmission $q): array
    {
        $key = $q->attributes->get('kunci');
        if ($old = self::existing($key, $q->input('external_ref'))) {
            return [$old, false];
        }
        try {
            return [TicketNumber::transaction(fn () => $q->service()->bot_mode === 'full' ? self::request($q, $key) : self::intake($q, $key)), true];
        } catch (UniqueConstraintViolationException $e) {
            // Dua pengiriman bersamaan dengan external_ref yang sama: yang kalah memakai hasil yang menang.
            return [self::existing($key, $q->input('external_ref')) ?? throw $e, false];
        }
    }

    private static function existing(ApiKey $key, string $ref): ServiceRequest|Intake|null
    {
        $i = Intake::where('api_key_id', $key->id)->where('external_ref', $ref)->first();

        return $i?->request ?? $i ?? ServiceRequest::where('api_key_id', $key->id)->where('external_ref', $ref)->first();
    }

    private static function request(BotSubmission $q, ApiKey $key): ServiceRequest
    {
        $s = $q->service();
        $r = ServiceRequest::create([
            'service_id' => $s->id, 'service_version_id' => $s->active_version_id, 'opd_id' => (int) $q->input('pemohon.opd_id'), 'user_id' => null,
            'title' => $q->input('judul'), 'channel' => 'bot', 'api_key_id' => $key->id, 'external_ref' => $q->input('external_ref'), 'contact_ref' => $q->input('contact_ref'),
            'contact_name' => $q->input('pemohon.nama'), 'contact_email' => $q->input('pemohon.email'), 'contact_phone' => $q->input('pemohon.hp'),
        ]);
        // Tautan dibuat lebih dulu, karena layanan tanpa verifikasi bisa langsung memicu kabar ke bot.
        RequestLinks::issue($r);
        app(WorkflowEngine::class)->submit($r, self::items($q->input('kebutuhan', [])), $q->input('isian', []), $q->file('berkas', []));
        $r = $r->fresh();
        Webhooks::request($r, 'diterima', "Permohonan Anda diterima dengan nomor {$r->ticket_no}. Pantau di tautan berikut.");

        return $r;
    }

    private static function intake(BotSubmission $q, ApiKey $key): Intake
    {
        $i = Intake::create([
            'ticket_no' => Intakes::nextTicket(), 'service_id' => $q->service()->id, 'opd_id' => (int) $q->input('pemohon.opd_id'), 'api_key_id' => $key->id,
            'external_ref' => $q->input('external_ref'), 'contact_ref' => $q->input('contact_ref'), 'name' => $q->input('pemohon.nama'),
            'email' => $q->input('pemohon.email'), 'phone' => $q->input('pemohon.hp'), 'title' => $q->input('judul'),
            'responses' => $q->input('isian', []), 'items' => self::items($q->input('kebutuhan', [])), 'status' => 'baru',
        ]);
        Intakes::storeFiles($i, $q->file('berkas', []));
        Intakes::notifyTeam("{$i->ticket_no} · Titipan berkas baru", "{$i->name} mengirim berkas {$q->service()->name} lewat {$key->name}. Layanan ini butuh akun; hubungi pemohonnya.", "/titipan?id={$i->id}");
        Webhooks::intake($i, 'perlu_akun', BotReply::intakeMessage($i));

        return $i;
    }

    /** Bentuk API ke bentuk mesin alur. */
    public static function items(mixed $rows): array
    {
        return array_values(array_map(fn ($i) => ['package_item_id' => (int) ($i['item_id'] ?? 0), 'stage_key' => (string) ($i['langkah'] ?? ''), 'data' => (array) ($i['isian'] ?? [])], is_array($rows) ? $rows : []));
    }

    /** Nama isian di pesan galat mengikuti nama yang dikirim bot. */
    public static function rename(array $errors): array
    {
        $out = [];
        foreach ($errors as $k => $v) {
            $out[preg_replace(['/^cards\./', '/^values\./', '/^items(?=\.|$)/'], ['isian.', 'isian.', 'kebutuhan'], $k)] = $v;
        }

        return $out;
    }
}

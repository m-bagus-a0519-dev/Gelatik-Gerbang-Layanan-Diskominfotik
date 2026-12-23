<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\ServiceRequest;
use App\Models\User;

/** Asal permohonan tanpa akun (surat resmi atau bot), kontak pemohon, dan tautan status; null bila lewat akun. */
final class LetterPresenter
{
    public static function for(ServiceRequest $r, User $u): ?array
    {
        if (! in_array($r->channel, ['letter', 'bot'], true)) {
            return null;
        }
        $contact = OnBehalf::seesContact($u, $r);
        $manages = OnBehalf::managesLink($u, $r);

        return [
            'source' => $r->channel, 'via' => $r->channel === 'bot' ? ($r->apiKey?->name ?? 'Bot') : null,
            'number' => $r->letter_number, 'date' => $r->letter_date?->toDateString(), 'signatory' => $r->signatory,
            'scan' => $r->letter_path ? "/permohonan/{$r->id}/surat" : null, 'scan_name' => $r->letter_name,
            'entered_by' => $u->role === Role::Opd ? OfficerNames::forOpd($r->enteredBy) : $r->enteredBy?->name,
            'contact_name' => $r->contact_name,
            'contact_email' => $contact ? $r->contact_email : null, 'contact_phone' => $contact ? $r->contact_phone : null,
            'can_manage_link' => $manages,
            'link' => $manages && $r->link && ! $r->link->revoked_at ? RequestLinks::url($r->link) : null,
        ];
    }
}

<?php

namespace App\Listeners;

use App\Events\Workflow\RequestCompleted;
use App\Models\Activity;
use App\Support\OpdAccounts;

/** Permohonan yang selesai membuat akun pemohonnya terverifikasi (docs/18 §2). Tidak pernah menjadikan Admin OPD. */
class VerifyApplicantOnCompletion
{
    public function handle(RequestCompleted $e): void
    {
        $u = $e->request->user;
        if ($u && OpdAccounts::verify($u, 'request')) {
            Activity::log(null, 'user_verified', "Akun {$u->email} terverifikasi otomatis: permohonan {$e->request->ticket_no} selesai.", true);
        }
    }
}

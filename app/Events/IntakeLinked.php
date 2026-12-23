<?php

namespace App\Events;

use App\Models\Intake;
use Illuminate\Foundation\Events\Dispatchable;

/** Titipan berkas ditautkan ke satu akun OPD; pemiliknya tinggal login, memeriksa, dan mengirim. */
class IntakeLinked
{
    use Dispatchable;

    public function __construct(public Intake $intake) {}
}

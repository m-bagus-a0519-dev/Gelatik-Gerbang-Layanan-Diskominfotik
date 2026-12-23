<?php

namespace App\Events\Workflow;

use App\Models\ServiceRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Tim Verifikasi menyatakan berkas lengkap dan meneruskan ke tim. */
class BerkasVerified
{
    use Dispatchable;

    public function __construct(public ServiceRequest $request) {}
}

<?php

namespace Modules\Agent\Support;

use App\Models\ApiKey;
use App\Models\FeatureSwitch;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Atas nama siapa alat dijalankan: satu akun, dan (untuk agen luar) kunci isi data bila dipasangkan. */
final class Caller
{
    public function __construct(public readonly User $user, public readonly ?ApiKey $key = null) {}

    /** Permohonan yang boleh dilihat akun ini, sama persis dengan di web. */
    public function requests(): Builder
    {
        return ServiceRequest::visibleTo($this->user)->where('status', '!=', 'draft');
    }

    /** Kunci API Layanan yang dipasangkan, hanya bila masih berlaku, tingkatnya cukup, dan modulnya menyala. */
    public function contentKey(): ?ApiKey
    {
        $k = $this->key?->contentKey;

        return $k && $k->module === 'layanan' && $k->level >= 5 && ! $k->blockedReason() && FeatureSwitch::enabled('modul_api') ? $k : null;
    }
}

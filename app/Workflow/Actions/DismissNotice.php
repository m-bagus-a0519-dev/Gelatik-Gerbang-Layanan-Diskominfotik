<?php

namespace App\Workflow\Actions;

use App\Models\Activity;
use App\Models\RequestStage;
use App\Workflow\StageGuard;
use Illuminate\Support\Facades\DB;

/** Tim memilih melanjutkan pekerjaan walau berkas sedang dikembalikan ke OPD. */
class DismissNotice
{
    public function __construct(private StageGuard $guard) {}

    public function handle(RequestStage $s): void
    {
        DB::transaction(function () use ($s) {
            $r = $this->guard->lock($s);
            if ($s->notice !== 'berkas_dikembalikan') {
                $this->guard->fail('stage', 'Tidak ada pemberitahuan untuk langkah ini.');
            }
            $s->update(['notice' => null]);
            Activity::log($r, 'notice_dismissed', "{$s->team->name} memilih melanjutkan pekerjaan.", true);
        });
    }
}

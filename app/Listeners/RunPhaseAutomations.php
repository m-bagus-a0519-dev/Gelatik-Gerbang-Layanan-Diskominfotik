<?php

namespace App\Listeners;

use App\Events\Workflow\PhaseCompleted;
use App\Models\FeatureSwitch;
use App\Workflow\Automations\Automation;
use App\Workflow\Definition;

/**
 * Menjalankan aksi otomatis yang tertulis di definisi fase (phase.on_complete) saat fase selesai.
 * Kelas aksi didaftarkan di config/workflow.php → automations; setiap aksi boleh punya sakelar sendiri.
 */
class RunPhaseAutomations
{
    public function handle(PhaseCompleted $e): void
    {
        $phase = Definition::of($e->request->version)->phase($e->phaseKey);
        foreach ($phase['on_complete'] ?? [] as $key => $value) {
            $class = config("workflow.automations.{$key}");
            if (! $class) {
                continue;
            }
            /** @var Automation $automation */
            $automation = app($class);
            if ($automation->featureSwitch() && ! FeatureSwitch::enabled($automation->featureSwitch())) {
                continue;
            }
            $automation->run($e->request, $value);
        }
    }
}

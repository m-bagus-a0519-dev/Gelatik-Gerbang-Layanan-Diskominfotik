<?php

namespace App\Workflow\Automations;

use App\Models\ServiceRequest;

/**
 * Kontrak aksi otomatis yang dijalankan saat fase selesai. $value = nilai dari definisi alur
 * (phase.on_complete.{kunci}). Daftarkan kelasnya di config/workflow.php → automations.
 */
interface Automation
{
    /** Kunci sakelar fitur yang harus aktif, atau null bila selalu jalan. */
    public function featureSwitch(): ?string;

    public function run(ServiceRequest $request, mixed $value): void;
}

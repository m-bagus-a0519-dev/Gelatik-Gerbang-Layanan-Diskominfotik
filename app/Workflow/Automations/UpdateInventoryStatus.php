<?php

namespace App\Workflow\Automations;

use App\Models\Activity;
use App\Models\CatalogApp;
use App\Models\ServiceRequest;

/** Memperbarui (atau membuat) entri aplikasi di Inventaris SPBE dengan status dari definisi fase. */
class UpdateInventoryStatus implements Automation
{
    public function featureSwitch(): ?string
    {
        return 'aksi_inventaris';
    }

    public function run(ServiceRequest $request, mixed $value): void
    {
        $status = (string) $value;
        if ($request->catalog_app_id) {
            CatalogApp::whereKey($request->catalog_app_id)->update(['status' => $status]);
        } else {
            $app = CatalogApp::create([
                'code' => 'APP-'.str_pad((string) (CatalogApp::count() + 1), 3, '0', STR_PAD_LEFT),
                'name' => $request->title, 'opd_name' => $request->opd->name, 'status' => $status,
            ]);
            $request->update(['catalog_app_id' => $app->id]);
        }
        Activity::log($request, 'inventory', "Aksi otomatis: status aplikasi di Inventaris SPBE menjadi \"{$status}\".");
    }
}

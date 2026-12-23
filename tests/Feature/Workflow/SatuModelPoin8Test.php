<?php

namespace Tests\Feature\Workflow;

use App\Models\FeatureSwitch;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Service;
use App\Workflow\LegacyTaskMigrator;

/**
 * Uji docs/09 poin 8 (satu model: Kebutuhan + Hasil kerja):
 * 8a. Kebutuhan jenis katalog tersinkron ke PackageItem (DecideItem tetap jalan).
 * 8b. Migrasi kartu & item lama idempoten, tidak mengubah snapshot versi terbit.
 * 8c. Sakelar editor_paket_lama bawaan nonaktif; layanan contoh lama (APP, SUB, PSE) tetap berjalan.
 */
class SatuModelPoin8Test extends WorkflowTestCase
{
    public function test_kebutuhan_katalog_tersinkron_ke_package_item(): void
    {
        $pkg = Package::where('code', 'pse-registrasi')->firstOrFail();
        $this->as('adminweb@spbe.test');
        $this->put("/paket/{$pkg->id}", [
            'name' => $pkg->name,
            'description' => $pkg->description,
            'is_active' => true,
            'needs' => [
                ['key' => 'pilih_aplikasi', 'label' => 'Aplikasi yang didaftarkan', 'kind' => 'catalog', 'catalog_source' => 'aplikasi_opd', 'when' => 'submission'],
            ],
        ])->assertRedirect();

        $item = PackageItem::where('package_id', $pkg->id)->where('name', 'Aplikasi yang didaftarkan')->first();
        $this->assertNotNull($item);
        $this->assertSame('aplikasi_opd', $item->catalog_source);
        $this->assertSame($item->id, $pkg->fresh()->needs[0]['legacy_item_id']);
    }

    public function test_migrasi_idempoten_dan_snapshot_layanan_terbit_tidak_berubah(): void
    {
        $snapshotsBefore = Service::with('activeVersion')->get()
            ->mapWithKeys(fn ($s) => [$s->code => $s->activeVersion?->package_snapshot])->all();

        $first = LegacyTaskMigrator::migrateAll();
        $this->assertGreaterThan(0, $first['packages']);
        $this->assertGreaterThan(0, $first['items'] + $first['cards']);

        // Jalankan kedua kali: idempoten (tidak ada duplikasi).
        $second = LegacyTaskMigrator::migrateAll();
        $this->assertSame(0, $second['packages']);
        $this->assertSame(0, $second['items']);
        $this->assertSame(0, $second['cards']);
        $this->assertSame(0, $second['outputs']);

        // Snapshot versi terbit tidak berubah.
        foreach ($snapshotsBefore as $code => $snap) {
            $after = Service::where('code', $code)->first()?->activeVersion?->package_snapshot;
            $this->assertSame($snap, $after, "Snapshot layanan {$code} berubah setelah migrasi.");
        }
    }

    public function test_sakelar_editor_paket_lama_nonaktif_dan_layanan_contoh_tetap_jalan(): void
    {
        $this->assertFalse(FeatureSwitch::enabled('editor_paket_lama'));

        LegacyTaskMigrator::migrateAll();

        foreach (['APP', 'SUB', 'PSE'] as $code) {
            $r = $this->submit($code);
            $this->assertNotEmpty($r->ticket_no);
            $this->assertSame('verifikasi', $r->fresh()->status);
        }
    }
}

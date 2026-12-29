<?php

namespace Tests\Feature\Workflow;

use App\Models\FeatureSwitch;
use App\Models\Package;
use App\Models\Service;
use App\Workflow\LegacyTaskMigrator;

/**
 * Uji docs/09 poin 8 (satu model: Kebutuhan + Hasil kerja):
 * 8a. Item dan kebutuhan lama tetap utuh saat tugas disimpan (diganti tulisan biasa, docs/28 R0).
 * 8b. Migrasi kartu & item lama idempoten, tidak mengubah snapshot versi terbit.
 * 8c. Sakelar editor_paket_lama bawaan nonaktif; layanan contoh lama (APP, SUB, PSE) tetap berjalan.
 */
class SatuModelPoin8Test extends WorkflowTestCase
{
    /** docs/28 R0: menyimpan tulisan tugas tidak menyentuh daftar kebutuhan dan item lama. */
    public function test_menyimpan_tugas_tidak_mengubah_data_lama(): void
    {
        LegacyTaskMigrator::migrateAll();
        $pkg = Package::with('items')->where('code', 'infra-subdomain')->firstOrFail();
        $this->as('adminweb@spbe.test');
        $this->put("/paket/{$pkg->id}", ['name' => $pkg->name, 'is_active' => true, 'request_detail' => 'Nama subdomain', 'requirements' => null,
            'items' => $pkg->items->map(fn ($i) => $i->only(['id', 'name', 'description', 'catalog_source', 'fields']))->all()])->assertSessionHasNoErrors();
        $this->assertSame($pkg->needs, $pkg->fresh()->needs);
        $this->assertSame($pkg->items->modelKeys(), $pkg->fresh()->items->modelKeys());
        $this->assertSame(['Nama subdomain', null], [$pkg->fresh()->request_detail, $pkg->fresh()->requirements]);
        LegacyTaskMigrator::migrateAll();
        $this->assertSame('Nama subdomain', $pkg->fresh()->request_detail, 'Tulisan tim tidak ditimpa');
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

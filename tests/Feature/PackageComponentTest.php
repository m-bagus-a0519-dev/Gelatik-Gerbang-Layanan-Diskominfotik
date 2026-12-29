<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Package;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Penyusun paket menerima jenis komponen kartu dan pengaturannya, dan menolak yang tidak valid. */
class PackageComponentTest extends TestCase
{
    use RefreshDatabase;

    /** Seeder sendiri agar kelas ini lulus juga saat dijalankan terpisah (sebelumnya bergantung urutan tes). */
    protected bool $seed = true;

    protected function beforeRefreshingDatabase(): void
    {
        \Illuminate\Support\Facades\Storage::fake();
    }

    /** Anggota tim pemilik paket: sejak Tahap A hanya mereka (dan superadmin) yang mengubah paket. */
    private function memberOf(Package $pkg): User
    {
        return User::whereHas('memberships', fn ($m) => $m->where('team_id', $pkg->team_id)->where('role', 'anggota'))->firstOrFail();
    }

    private function simpan(array $komponen): TestResponse
    {
        $pkg = Package::whereHas('team', fn ($t) => $t->whereHas('memberships'))->firstOrFail();
        $admin = $this->memberOf($pkg);

        return $this->actingAs($admin)->put("/paket/{$pkg->id}", [
            'name' => $pkg->name, 'is_active' => true, 'items' => [],
            'cards' => [['title' => 'Uji komponen', 'kind' => 'request', 'show_when' => 'manual', 'components' => [$komponen]]],
        ]);
    }

    public function test_pengaturan_angka_dan_pilihan_disimpan(): void
    {
        $this->simpan(['key' => 'jumlah', 'label' => 'Jumlah', 'type' => 'number', 'min' => 0, 'max' => 10, 'unit' => 'orang'])->assertSessionHasNoErrors();

        $komponen = Card::where('title', 'Uji komponen')->latest('id')->firstOrFail()->components[0];
        $this->assertSame(['min' => 0, 'max' => 10, 'unit' => 'orang'], ['min' => $komponen['min'], 'max' => $komponen['max'], 'unit' => $komponen['unit']]);
    }

    public function test_jenis_url_disimpan_dengan_bantuan(): void
    {
        $this->simpan(['key' => 'tautan', 'label' => 'Tautan', 'type' => 'url', 'hint' => 'Contoh: https://contoh.go.id'])->assertSessionHasNoErrors();

        $this->assertSame('Contoh: https://contoh.go.id', Card::where('title', 'Uji komponen')->firstOrFail()->components[0]['hint']);
    }

    public function test_jenis_tanggal_disimpan(): void
    {
        $this->simpan(['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date'])->assertSessionHasNoErrors();

        $this->assertSame('date', Card::where('title', 'Uji komponen')->firstOrFail()->components[0]['type']);
    }

    /** docs/28 A7 */
    public function test_jenis_jam_dan_email_disimpan(): void
    {
        $jenis = fn () => Card::where('title', 'Uji komponen')->latest('id')->firstOrFail()->components[0];
        $this->simpan(['key' => 'jam', 'label' => 'Jam mulai', 'type' => 'time'])->assertSessionHasNoErrors();
        $this->assertSame('time', $jenis()['type']);
        $this->simpan(['key' => 'surel', 'label' => 'Email', 'type' => 'email', 'prefill' => 'user_email'])->assertSessionHasNoErrors();
        $this->assertSame(['email', 'user_email'], [$jenis()['type'], $jenis()['prefill']]);
    }

    public function test_jenis_multi_disimpan_dengan_opsi(): void
    {
        $this->simpan(['key' => 'layanan', 'label' => 'Layanan', 'type' => 'multi', 'options' => ['Domain', 'Data']])->assertSessionHasNoErrors();

        $this->assertSame(['Domain', 'Data'], Card::where('title', 'Uji komponen')->latest('id')->firstOrFail()->components[0]['options']);
    }

    public function test_pilihan_tanpa_opsi_ditolak(): void
    {
        $this->simpan(['key' => 'layanan', 'label' => 'Layanan', 'type' => 'multi', 'options' => []])
            ->assertSessionHasErrors('cards.0.components.0.options');
        $this->simpan(['key' => 'kategori', 'label' => 'Kategori', 'type' => 'choice'])
            ->assertSessionHasErrors('cards.0.components.0.options');
    }

    public function test_batas_angka_terbalik_ditolak(): void
    {
        $this->simpan(['key' => 'jumlah', 'label' => 'Jumlah', 'type' => 'number', 'min' => 10, 'max' => 5])
            ->assertSessionHasErrors('cards.0.components.0.max');
    }

    public function test_jenis_komponen_tidak_dikenal_ditolak(): void
    {
        $this->simpan(['key' => 'pilih', 'label' => 'Pilih', 'type' => 'dropdown', 'options' => ['A']])
            ->assertSessionHasErrors('cards.0.components.0.type');
        $this->assertSame(0, Card::where('title', 'Uji komponen')->count());
    }

    /** B-2: menyimpan ulang paket apa adanya tidak boleh mengubah kartu dan item (wajib, template, opsi). */
    public function test_simpan_ulang_paket_tidak_menghilangkan_pengaturan(): void
    {
        $admin = User::where('email', 'superadmin@spbe.test')->firstOrFail();
        foreach (Package::with(['cards', 'items'])->get() as $pkg) {
            $before = [$pkg->cards->pluck('components')->all(), $pkg->items->pluck('fields')->all()];
            $this->actingAs($admin)->put("/paket/{$pkg->id}", [
                'name' => $pkg->name, 'description' => $pkg->description, 'is_active' => $pkg->is_active,
                'items' => $pkg->items->map(fn ($i) => $i->only(['id', 'name', 'description', 'catalog_source', 'fields']))->all(),
                'cards' => $pkg->cards->map(fn ($c) => $c->only(['id', 'title', 'description', 'kind', 'show_when', 'components']))->all(),
            ])->assertSessionHasNoErrors();
            $pkg->load(['cards', 'items']);
            $this->assertEquals($before, [$pkg->cards->pluck('components')->all(), $pkg->items->pluck('fields')->all()], "Paket {$pkg->code} berubah setelah disimpan ulang.");
        }
    }

    public function test_wajib_template_dan_opsi_berkoma_tersimpan(): void
    {
        $tpl = \App\Models\DocumentTemplate::firstOrFail();
        $pkg = Package::where('team_id', $tpl->team_id)->firstOrFail();
        $admin = $this->memberOf($pkg);
        $this->actingAs($admin)->put("/paket/{$pkg->id}", [
            'name' => $pkg->name, 'is_active' => true,
            'items' => [['name' => 'Laporan', 'fields' => [['key' => 'frekuensi', 'label' => 'Frekuensi', 'type' => 'select', 'required' => true, 'options' => ['Bulanan', '', 'Triwulan, atau sesuai kebutuhan']]]]],
            'cards' => [['title' => 'Uji komponen', 'kind' => 'request', 'show_when' => 'manual', 'components' => [
                ['key' => 'surat', 'label' => 'Surat', 'type' => 'upload', 'required' => true, 'template_id' => $tpl->id],
            ]]],
        ])->assertSessionHasNoErrors();

        $c = Card::where('title', 'Uji komponen')->firstOrFail()->components[0];
        $this->assertTrue($c['required']);
        $this->assertSame($tpl->id, $c['template_id']);
        $f = $pkg->items()->where('name', 'Laporan')->firstOrFail()->fields[0];
        $this->assertTrue($f['required']);
        $this->assertSame(['Bulanan', 'Triwulan, atau sesuai kebutuhan'], $f['options']);
    }

    public function test_template_tim_lain_ditolak_dan_pilihan_item_tanpa_opsi_ditolak(): void
    {
        $pkg = Package::whereHas('team', fn ($t) => $t->whereHas('memberships'))->firstOrFail();
        $other = \App\Models\DocumentTemplate::whereNotIn('team_id', $pkg->team->familyIds())->first();
        if ($other) {
            $this->simpan(['key' => 'surat', 'label' => 'Surat', 'type' => 'upload', 'template_id' => $other->id])
                ->assertSessionHasErrors('cards.0.components.0.template_id');
        }
        $this->actingAs($this->memberOf($pkg))->put("/paket/{$pkg->id}", [
            'name' => $pkg->name, 'is_active' => true, 'cards' => [],
            'items' => [['name' => 'X', 'fields' => [['key' => 'f', 'label' => 'F', 'type' => 'select', 'options' => ['', ' ']]]]],
        ])->assertSessionHasErrors('items.0.fields.0.options');
    }
}

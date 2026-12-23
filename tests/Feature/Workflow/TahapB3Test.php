<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\Service;
use App\Models\User;
use App\Workflow\CardValueRules;
use App\Workflow\Definition;
use App\Workflow\DefinitionValidator;

/** Tahap B3: tabel isian berulang (F-5), isian bersyarat (F-7), verifikasi hanya bila ada isian diperiksa (Fitur 43). */
class TahapB3Test extends WorkflowTestCase
{
    private function rapat(array $card): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs(User::where('email', 'opd.bkd@spbe.test')->first())->post('/layanan/RPT/ajukan', ['title' => 'Rapat koordinasi', 'cards' => ['s_rapat' => $card]]);
    }

    private function base(): array
    {
        return ['judul' => 'Rakor SPBE', 'tanggal' => '2026-12-20', 'jam' => '09.00–11.00 WIB', 'peserta' => '40'];
    }

    public function test_tabel_isian_berulang_disimpan_per_baris_dan_diperiksa(): void
    {
        $this->rapat($this->base() + ['rekam' => '0', 'narasumber' => [['nama' => 'Bu Rina', 'email' => 'rina@x.go.id'], ['nama' => '', 'email' => ''], ['nama' => 'Pak Andi']]])
            ->assertSessionHasNoErrors();
        $ci = CardInstance::where('service_card_key', 'rapat')->latest('id')->first();
        $this->assertSame([['nama' => 'Bu Rina', 'email' => 'rina@x.go.id'], ['nama' => 'Pak Andi']], $ci->responses['narasumber'], 'Baris kosong dibuang');

        $comp = ['key' => 't', 'type' => 'table', 'label' => 'T', 'max_rows' => 1, 'columns' => [['key' => 'n', 'label' => 'Jumlah', 'type' => 'number']]];
        $this->assertNotNull(CardValueRules::error($comp, CardValueRules::normalize($comp, [['n' => 'abc']])));
        $this->assertNotNull(CardValueRules::error($comp, CardValueRules::normalize($comp, [['n' => '1'], ['n' => '2']])), 'Lebih dari batas baris');
        $this->assertNotNull(CardValueRules::error($comp + ['required' => true], CardValueRules::normalize($comp, [['n' => '']])), 'Wajib minimal satu baris');
    }

    public function test_isian_bersyarat_hanya_wajib_saat_tampil(): void
    {
        $this->rapat($this->base() + ['rekam' => '0'])->assertSessionHasNoErrors();
        $this->rapat($this->base() + ['rekam' => '1'])->assertSessionHasErrors('cards.s_rapat.email_rekaman');
        $this->rapat($this->base() + ['rekam' => '1', 'email_rekaman' => 'humas@x.go.id'])->assertSessionHasNoErrors();
        $this->rapat($this->base() + ['rekam' => '0', 'email_rekaman' => 'tidak.dipakai@x.go.id'])->assertSessionHasNoErrors();
        $ci = CardInstance::where('service_card_key', 'rapat')->latest('id')->first();
        $this->assertNull($ci->responses['email_rekaman'], 'Isian tersembunyi tidak disimpan');
    }

    public function test_verifikasi_dilewati_bila_tidak_ada_isian_diperiksa(): void
    {
        $svc = Service::where('code', 'SUB')->first();
        $v = $svc->activeVersion;
        $def = $v->definition;
        foreach ($def['phases'][0]['service_cards'][0]['components'] as &$c) {
            $c['verify'] = false;
        }
        unset($c);
        $v->update(['definition' => $def]);
        $this->assertFalse(Definition::of($v->fresh())->needsVerification($def['phases'][0]));

        $r = $this->submit('SUB');
        $this->assertSame('done', $this->st($r, 'f1.ver')->status);
        $this->assertSame('ready', $this->st($r, 'dns')->status);
        $this->assertSame('diproses', $r->fresh()->status);

        $legacy = ['verification_mode' => 'manual', 'phases' => [['key' => 'f1', 'stages' => []]]];
        $this->assertTrue((new Definition($legacy))->needsVerification($legacy['phases'][0]), 'Fase bentuk lama selalu diperiksa');
    }

    public function test_isian_bersyarat_harus_bergantung_pada_pilihan(): void
    {
        $def = Service::where('code', 'RPT')->first()->activeVersion->definition;
        $this->assertSame([], DefinitionValidator::errors((new DefinitionValidator)->validate($def)));
        $def['phases'][0]['service_cards'][0]['components'][6]['show_if'] = ['key' => 'judul', 'value' => 'x'];
        $msgs = array_column(DefinitionValidator::errors((new DefinitionValidator)->validate($def)), 'message');
        $this->assertTrue(collect($msgs)->contains(fn ($m) => str_contains($m, 'bergantung pada isian yang bukan ya/tidak')));
    }

    public function test_paket_menyimpan_tabel_dan_syarat(): void
    {
        $pkg = \App\Models\Package::where('code', 'pse-registrasi')->first();
        $cards = $pkg->cards->map(fn ($c) => $c->only(['id', 'title', 'description', 'kind', 'show_when', 'components']))->all();
        $cards[0]['components'][] = ['key' => 'server', 'type' => 'table', 'label' => 'Daftar server', 'required' => false, 'max_rows' => 5,
            'columns' => [['key' => 'ip', 'label' => 'IP', 'type' => 'text']], 'show_if' => ['key' => 'kategori', 'value' => 'Strategis']];
        $this->actingAs(User::where('email', 'pse@spbe.test')->first())
            ->put("/paket/{$pkg->id}", ['name' => $pkg->name, 'is_active' => true, 'items' => [], 'cards' => $cards])->assertSessionHasNoErrors();
        $saved = collect($pkg->cards()->first()->components)->firstWhere('key', 'server');
        $this->assertSame('table', $saved['type']);
        $this->assertSame(['key' => 'kategori', 'value' => 'Strategis'], $saved['show_if']);
        $this->assertSame(5, $saved['max_rows']);
    }
}

<?php

namespace Tests\Unit;

use App\Models\Package;
use App\Models\Team;
use App\Workflow\Flow\FlowCompiler;
use App\Workflow\Flow\FlowGraph;
use App\Workflow\Flow\FlowNeeds;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

/** Logika murni penerjemah gambar alur (tanpa basis data): bentuk gambar, sumber kebutuhan, dan hasil terjemahan. */
final class PenyusunAlurTest extends TestCase
{
    protected function setUp(): void
    {
        $app = new Container;
        $app->instance('config', new Repository(['workflow' => ['standard_fields' => ['nama_aplikasi' => 'Nama aplikasi']]]));
        Container::setInstance($app);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    public function test_kotak_opd_di_tengah_membagi_alur_dan_verifikasi_hanya_bila_digambar(): void
    {
        $g = $this->graph(['v1' => 'verif', 't1' => 'team', 't2' => 'team', 'v2' => 'verif', 'o1' => 'opd', 't3' => 'team'],
            ['start>v1', 'v1>t1', 't1>t2', 't2>v2', 'v2>o1', 'o1>t3']);
        $this->assertSame([], $g->errors);
        [$satu, $dua] = $this->compile($g);
        $this->assertSame(['ver'], $satu['stages'][0]['after']);
        $this->assertSame(['t1'], $satu['stages'][1]['after']);
        $this->assertTrue($satu['verify']);
        $this->assertArrayNotHasKey('closing', $satu);
        $this->assertSame('opd', $dua['opened_by']);
        $this->assertSame('team', $dua['closing']);
        $this->assertSame([], $dua['service_cards']); // ada kunci tanpa isian = mesin lulus verifikasi otomatis
        $this->assertFalse($dua['verify']);
    }

    public function test_hasil_tim_sebelumnya_dipakai_dan_sisanya_ditanyakan_ke_opd(): void
    {
        $g = $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1', 't1>t2']);
        $needs = new FlowNeeds($g, $this->packages());
        $this->assertSame(['a:dok'], $needs->reads['t2']);
        $this->assertSame([['need' => 'alamat server', 'label' => 'Alamat server', 'teams' => ['B']]], $needs->unasked['start']);

        $asked = $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1', 't1>t2'],
            ['later' => ['components' => [['key' => 'ip', 'type' => 'text', 'label' => 'IP', 'need' => 'alamat server', 'verify' => true]]]]);
        $needs = new FlowNeeds($asked, $this->packages());
        $this->assertSame([], $needs->unasked);
        $stages = (new FlowCompiler($asked, $needs, $this->packages()))->phases()[0]['stages'];
        $this->assertArrayNotHasKey('start_card', $stages[0]);
        $this->assertSame('f_start_later', $stages[1]['start_card']['key']);
        $this->assertArrayNotHasKey('verify', $stages[1]['start_card']['components'][0]);
    }

    public function test_tanpa_garis_tidak_dibaca_dan_gambar_salah_ditolak(): void
    {
        $sejajar = $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1', 'start>t2']);
        $this->assertContains('dokumen', array_column((new FlowNeeds($sejajar, $this->packages()))->unasked['start'], 'need'));

        $this->assertStringContainsString('garis masuk', $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1'])->errors[0]['message']);
        $this->assertStringContainsString('melingkar', $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1', 't1>t2', 't2>t1'])->errors[0]['message']);
        // docs/09 poin 1: kotak OPD yang dilompati jalur paralel kini menjadi kotak OPD cabang (sah, bukan error).
        $cabang = $this->graph(['t1' => 'team', 'o1' => 'opd', 't2' => 'team'], ['start>t1', 't1>o1', 'o1>t2', 't1>t2']);
        $this->assertSame([], $cabang->errors);
        $this->assertSame('branch', $cabang->opdRoles['o1']);
        // Garis melingkar tetap ditolak.
        $siklus = $this->graph(['t1' => 'team', 'v1' => 'verif', 't2' => 'team'], ['start>t1', 't1>v1', 'v1>t2', 't2>v1']);
        $this->assertNotSame([], $siklus->errors);
    }

    private function graph(array $boxes, array $lines, array $start = []): FlowGraph
    {
        $nodes = [['id' => 'start', 'kind' => 'start'] + $start, ['id' => 'end', 'kind' => 'end']];
        foreach ($boxes as $id => $kind) {
            $nodes[] = ['id' => $id, 'kind' => $kind] + ($kind === 'team' ? ['team' => $id === 't1' ? 'A' : 'B', 'package' => $id === 't1' ? 'a' : 'b'] : []);
        }

        return new FlowGraph(['nodes' => $nodes, 'edges' => array_map(fn ($l) => array_combine(['from', 'to'], explode('>', $l)), $lines)]);
    }

    private function compile(FlowGraph $g): array
    {
        return (new FlowCompiler($g, new FlowNeeds($g, $this->packages()), $this->packages()))->phases();
    }

    private function packages(): Collection
    {
        $make = function (string $code, string $team, array $outputs, array $needs) {
            $p = new Package(['code' => $code, 'name' => "Tugas {$team}", 'outputs' => $outputs, 'needs' => $needs]);

            return $p->setRelation('team', new Team(['code' => $team]))->setRelation('items', new Collection)->setRelation('cards', new Collection);
        };

        return new Collection([
            'a' => $make('a', 'A', [['key' => 'dok', 'label' => 'Dokumen']], []),
            'b' => $make('b', 'B', [], [['key' => 'd', 'label' => 'dokumen'], ['key' => 's', 'label' => 'Alamat server']]),
        ]);
    }

    public function test_kebutuhan_belum_ditanyakan_otomatis_jadi_formulir_susulan(): void
    {
        $g = $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1', 't1>t2']);
        $needs = new FlowNeeds($g, $this->packages());
        $stages = (new FlowCompiler($g, $needs, $this->packages()))->phases()[0]['stages'];
        $this->assertArrayNotHasKey('start_card', $stages[0]);
        $this->assertSame('f_start_later', $stages[1]['start_card']['key']);
        $this->assertSame('Alamat server', $stages[1]['start_card']['components'][0]['label']);
    }

    public function test_verifikasi_di_tengah_menjadi_tahap_tim_biasa(): void
    {
        $g = $this->graph(['t1' => 'team', 'v1' => 'verif', 't2' => 'team'], ['start>t1', 't1>v1', 'v1>t2']);
        $this->assertSame([], $g->errors);
        $this->assertSame('team', $g->verifRoles['v1']);
        $stages = $this->compile($g)[0]['stages'];
        $vStage = collect($stages)->firstWhere('key', 'v1');
        $this->assertSame('VER', $vStage['team']);
        $this->assertSame(['t1'], $vStage['after']);
    }
}

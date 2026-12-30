<?php

namespace Tests\Unit;

use App\Models\Package;
use App\Models\Team;
use App\Workflow\Flow\FlowCompiler;
use App\Workflow\Flow\FlowGraph;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;

/** Logika murni penerjemah gambar alur (tanpa basis data): bentuk gambar dan hasil terjemahan. */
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

    /** docs/28 R10: tanpa pilihan "Kirim hasil dulu, lalu mulai bagian baru", kotak OPD di jalur tunggal hanya meminta data. */
    public function test_kotak_opd_di_tengah_tetap_satu_fase(): void
    {
        $g = $this->graph(['t1' => 'team', 'o1' => 'opd', 't2' => 'team', 'v1' => 'verif'], ['start>t1', 't1>o1', 'o1>t2', 't2>v1']);
        $this->assertSame([], $g->errors);
        $phases = $this->compile($g);
        $this->assertCount(1, $phases);
        $this->assertArrayNotHasKey('closing', $phases[0]);
        $stages = array_column($phases[0]['stages'], null, 'key');
        $this->assertSame('opd', $stages['o1']['type']);
        $this->assertSame([['t1'], ['o1']], [$stages['o1']['after'], $stages['t2']['after']]);
    }

    public function test_pilihan_banyak_fase_membagi_alur_dan_verifikasi_hanya_bila_digambar(): void
    {
        $g = $this->graph(['v1' => 'verif', 't1' => 'team', 't2' => 'team', 'v2' => 'verif', 'o1' => 'opd+', 't3' => 'team'],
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

    public function test_kebutuhan_tidak_dicocokkan_dan_tidak_menjadi_pertanyaan_otomatis(): void
    {
        $stages = $this->compile($this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1', 't1>t2']))[0]['stages'];
        $this->assertSame([[], []], array_column($stages, 'reads'));
        $this->assertSame([], array_column($stages, 'start_card'));
    }

    public function test_gambar_salah_ditolak(): void
    {
        $this->assertStringContainsString('garis masuk', $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1'])->errors[0]['message']);
        $this->assertStringContainsString('melingkar', $this->graph(['t1' => 'team', 't2' => 'team'], ['start>t1', 't1>t2', 't2>t1'])->errors[0]['message']);
        // docs/09 poin 1: kotak OPD yang dilompati jalur paralel kini menjadi kotak OPD cabang (sah, bukan error).
        $cabang = $this->graph(['t1' => 'team', 'o1' => 'opd', 't2' => 'team'], ['start>t1', 't1>o1', 'o1>t2', 't1>t2']);
        $this->assertSame([], $cabang->errors);
        $this->assertSame('branch', $cabang->opdRoles['o1']);
        // Fase baru hanya bisa dibuka kotak yang dilewati semua jalur.
        $fase = $this->graph(['t1' => 'team', 'o1' => 'opd+', 't2' => 'team'], ['start>t1', 't1>o1', 'o1>t2', 't1>t2']);
        $this->assertSame('o1', $fase->errors[0]['node']);
        // Garis melingkar tetap ditolak.
        $siklus = $this->graph(['t1' => 'team', 'v1' => 'verif', 't2' => 'team'], ['start>t1', 't1>v1', 'v1>t2', 't2>v1']);
        $this->assertNotSame([], $siklus->errors);
    }

    private function graph(array $boxes, array $lines, array $start = []): FlowGraph
    {
        $nodes = [['id' => 'start', 'kind' => 'start'] + $start, ['id' => 'end', 'kind' => 'end']];
        foreach ($boxes as $id => $kind) {
            $nodes[] = ['id' => $id, 'kind' => rtrim($kind, '+')] + (str_ends_with($kind, '+') ? ['new_phase' => true] : []) + ($kind === 'team' ? ['team' => $id === 't1' ? 'A' : 'B', 'package' => $id === 't1' ? 'a' : 'b'] : []);
        }

        return new FlowGraph(['nodes' => $nodes, 'edges' => array_map(fn ($l) => array_combine(['from', 'to'], explode('>', $l)), $lines)]);
    }

    private function compile(FlowGraph $g): array
    {
        return (new FlowCompiler($g, $this->packages()))->phases();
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

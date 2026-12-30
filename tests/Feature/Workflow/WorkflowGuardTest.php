<?php

namespace Tests\Feature\Workflow;

use App\Models\Card;
use App\Models\CardInstance;
use App\Models\RequestItem;
use App\Models\PackageItem;
use App\Models\CatalogApp;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Pemrograman defensif: setiap tindakan pada status yang salah harus DITOLAK oleh mesin alur,
 * terlepas dari apa yang ditampilkan antarmuka.
 */
class WorkflowGuardTest extends WorkflowTestCase
{
    private function rejects(callable $fn, string $why): void
    {
        try {
            $fn();
        } catch (ValidationException|ModelNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail("Seharusnya ditolak: {$why}");
    }

    public function test_mulai_kerjakan_ditolak_bila_tahap_belum_siap_atau_sudah_jalan(): void
    {
        $r = $this->submit('SUB');
        $this->as('infra@spbe.test');
        $this->rejects(fn () => $this->e->accept($this->st($r, 'dns')), 'tahap masih menunggu verifikasi');

        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'dns'));
        $this->rejects(fn () => $this->e->accept($this->st($r, 'dns')), 'tahap sudah dikerjakan');
    }

    public function test_selesai_ditolak_bila_belum_dikerjakan_atau_bukan_tahap_tim(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->rejects(fn () => $this->e->complete($this->st($r, 'f1.ver'), null), 'verifikasi bukan tahap tim');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->rejects(fn () => $this->e->complete($this->st($r, 'dns'), null), 'tahap belum dimulai');
    }

    public function test_tindakan_verifikasi_ditolak_pada_jenis_atau_status_yang_salah(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->rejects(fn () => $this->e->verify($this->st($r, 'dns')), 'verify pada tahap tim');
        $this->rejects(fn () => $this->e->returnToOpd($this->st($r, 'f1.kons'), 'x'), 'kembalikan pada konsolidasi');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->rejects(fn () => $this->e->verify($this->st($r, 'f1.ver')), 'verifikasi dua kali');
        $this->rejects(fn () => $this->e->returnToOpd($this->st($r, 'f1.ver'), 'x'), 'kembalikan setelah lengkap');
    }

    public function test_konsolidasi_ditolak_bila_belum_siap_atau_tanpa_hasil(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->rejects(fn () => $this->e->consolidate($this->st($r, 'f1.kons'), 'Hasil', null, 'https://x.go.id', null), 'konsolidasi masih menunggu');
        $this->rejects(fn () => $this->e->consolidate($this->st($r, 'dns'), 'Hasil', null, 'https://x.go.id', null), 'konsolidasi pada tahap tim');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'dns'));
        $this->e->complete($this->st($r, 'dns'), null);
        $this->as('verifikasi@spbe.test');
        $this->rejects(fn () => $this->e->consolidate($this->st($r, 'f1.kons'), 'Hasil', null, null, null), 'tanpa berkas dan tautan');
        $this->assertSame('ready', $this->st($r, 'f1.kons')->status, 'Penolakan tidak mengubah status');
    }

    public function test_kembalikan_hanya_ke_tahap_yang_menjadi_syarat(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $this->respondAll($r);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));
        $this->as('uji.fungsi@spbe.test');
        $this->e->accept($this->st($r, 'uji_fungsi'));
        $this->rejects(fn () => $this->e->sendBack($this->st($r, 'uji_fungsi'), 'uji_beban', 'x'), 'uji beban bukan syarat uji fungsi');
        $this->rejects(fn () => $this->e->sendBack($this->st($r, 'uji_fungsi'), 'telaah_data', 'x'), 'tahap di fase lain');
        $this->rejects(fn () => $this->e->sendBack($this->st($r, 'f2.kons'), 'uji_fungsi', 'x'), 'langkah pengirim belum mendapat giliran');
    }

    public function test_jawab_tinjauan_ditolak_bila_tahap_tidak_sedang_ditinjau(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->rejects(fn () => $this->e->resolveReview($this->st($r, 'dns'), 'fixed', 'x'), 'tidak sedang ditinjau');
    }

    public function test_kartu_tertutup_tidak_bisa_direspons_lagi(): void
    {
        $r = $this->submit('SUB');
        $ci = CardInstance::where('service_request_id', $r->id)->where('status', 'responded')->first();
        $u = $this->as('opd.bkd@spbe.test');
        $this->rejects(fn () => $this->e->respondCard($ci, [], [], $u), 'kartu sudah dikirim');
    }

    public function test_isian_wajib_kartu_divalidasi(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'perbaiki');
        $ci = CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->first();
        $u = $this->as('opd.bkd@spbe.test');
        $this->rejects(fn () => $this->e->respondCard($ci, ['catatan' => ''], [], $u), 'catatan perbaikan wajib');
        $this->assertSame('open', $ci->fresh()->status);
    }

    public function test_semua_tindakan_ditolak_setelah_permohonan_ditutup(): void
    {
        $r = $this->submit('SUB');
        $this->e->cancel($r, 'batal');
        $this->as('verifikasi@spbe.test');
        $this->rejects(fn () => $this->e->verify($this->st($r, 'f1.ver')), 'verifikasi setelah dibatalkan');
        $this->rejects(fn () => $this->e->cancel($r->fresh(), 'lagi'), 'batal dua kali');
        $this->rejects(fn () => $this->e->reject($this->st($r, 'f1.ver'), 'x'), 'tolak setelah dibatalkan');
        $this->assertSame('dibatalkan', $r->fresh()->status);
    }

    public function test_keputusan_item_hanya_untuk_tahap_pemilik_dan_nilai_sah(): void
    {
        $item = PackageItem::where('name', 'Data dari katalog')->first();
        $r = $this->submit('APP', 'opd.bkd@spbe.test', [['package_item_id' => $item->id, 'stage_key' => 'telaah_data', 'data' => ['catalog_app_id' => CatalogApp::first()->id, 'keperluan' => 'x']]]);
        $ri = RequestItem::where('service_request_id', $r->id)->first();
        $this->as('ids@spbe.test');
        $this->rejects(fn () => $this->e->decideItem($ri, $this->st($r, 'telaah_data'), 'approved', null), 'tahap belum dikerjakan');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->rejects(fn () => $this->e->decideItem($ri, $this->st($r, 'telaah_data'), 'mungkin', null), 'keputusan tidak dikenal');
        $this->rejects(fn () => $this->e->decideItem($ri, $this->st($r, 'f1.ver'), 'approved', null), 'item bukan milik tahap verifikasi');
        $this->assertNull($ri->fresh()->decision);
    }

    public function test_kartu_dari_paket_lain_tidak_bisa_dimunculkan(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'dns'));
        $foreign = Card::where('title', 'Perbaikan temuan')->first();
        $this->rejects(fn () => $this->e->showCard($this->st($r, 'dns'), $foreign->id, null), 'kartu milik paket uji');
    }

    public function test_tahap_paralel_menunggu_semua_syarat(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $this->respondAll($r);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));
        foreach (['uji_fungsi' => 'uji.fungsi', 'uji_integrasi' => 'uji.integrasi', 'uji_beban' => 'uji.beban'] as $key => $user) {
            $this->as("{$user}@spbe.test");
            $this->e->accept($this->st($r, $key));
            $this->respondAll($r, $key);
            $this->as("{$user}@spbe.test");
            $this->e->complete($this->st($r, $key), null);
            $this->assertSame('waiting', $this->st($r, 'f2.kons')->status, 'Konsolidasi menunggu semua uji');
        }
    }

    public function test_pesan_teknis_dengan_dan_tanpa_balasan(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'));
        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'dns'));
        $info = $this->e->messageOpd($this->st($r, 'dns'), 'Sekadar info', false);
        $this->assertSame('closed', $info->status);
        $this->assertSame('in_progress', $this->st($r, 'dns')->status);
        $ask = $this->e->messageOpd($this->st($r, 'dns'), 'Mohon IP server', true);
        $this->assertSame('open', $ask->status);
        $this->assertSame('waiting_opd', $this->st($r, 'dns')->status);
        $this->respondAll($r, 'dns');
        $this->assertSame('in_progress', $this->st($r, 'dns')->status);
    }

    public function test_lanjutkan_pekerjaan_menghapus_pemberitahuan(): void
    {
        $r = $this->submit('APP');
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'x');
        $this->as('ids@spbe.test');
        $this->e->dismissNotice($this->st($r, 'telaah_data'));
        $this->assertNull($this->st($r, 'telaah_data')->notice);
        $this->assertSame('in_progress', $this->st($r, 'telaah_data')->status);
    }
}

<?php

namespace Tests\Feature\Workflow;

use App\Models\Activity;
use App\Models\FeatureSwitch;
use App\Models\User;

/**
 * Efek samping tindakan: siapa menerima notifikasi, catatan internal tidak bocor ke OPD,
 * dan aksi otomatis mengikuti sakelar. Menjaga perilaku saat efek samping dipindah ke event/listener.
 */
class WorkflowSideEffectTest extends WorkflowTestCase
{
    private ?string $ticket = null;

    /** Jumlah notifikasi belum dibaca untuk permohonan yang sedang diuji (data contoh seeder diabaikan). */
    private function unread(string $email, string $needle): int
    {
        return User::where('email', $email)->first()->unreadNotifications
            ->filter(fn ($n) => str_contains($n->data['title'], (string) $this->ticket) && str_contains($n->data['title'].' '.$n->data['body'], $needle))->count();
    }

    protected function submit(string $code, string $email = 'opd.bkd@spbe.test', array $items = []): \App\Models\ServiceRequest
    {
        $r = parent::submit($code, $email, $items);
        $this->ticket = $r->ticket_no;

        return $r;
    }

    public function test_notifikasi_mengikuti_alur(): void
    {
        $r = $this->submit('SUB', 'opd.bappeda@spbe.test');
        $this->assertSame(1, $this->unread('verifikasi@spbe.test', 'Berkas masuk'), 'Tim Verifikasi diberi tahu saat tahapnya siap');
        $this->assertSame(1, $this->unread('verifikasi2@spbe.test', 'Berkas masuk'), 'Semua anggota Tim Verifikasi');

        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), [], 'catatan rahasia');
        $this->assertSame(1, $this->unread('opd.bappeda@spbe.test', 'Berkas lengkap'));
        $this->assertSame(1, $this->unread('infra@spbe.test', 'Tugas baru siap'));
        $this->assertSame(0, $this->unread('sandi@spbe.test', $r->ticket_no), 'Tim yang tidak terlibat tidak diberi tahu');

        $this->as('infra@spbe.test');
        $this->e->accept($this->st($r, 'dns'));
        $this->e->complete($this->st($r, 'dns'), null);
        $this->assertSame(1, $this->unread('verifikasi@spbe.test', 'Siap kirim hasil akhir'));

        $this->as('verifikasi@spbe.test');
        $this->e->consolidate($this->st($r, 'f1.kons'), 'Konfirmasi', null, 'https://x.go.id', null);
        $this->assertSame(1, $this->unread('opd.bappeda@spbe.test', 'Hasil akhir tersedia'));
    }

    public function test_pelaku_tidak_menerima_notifikasi_atas_tindakannya_sendiri(): void
    {
        $r = $this->submit('SUB', 'opd.bappeda@spbe.test');
        $this->assertSame(0, $this->unread('opd.bappeda@spbe.test', $r->ticket_no));
    }

    public function test_pengembalian_dan_pembatalan_memberi_tahu_tim_terkait(): void
    {
        $r = $this->submit('APP');
        $this->as('ids@spbe.test');
        $this->e->accept($this->st($r, 'telaah_data'));
        $this->as('verifikasi@spbe.test');
        $this->e->returnToOpd($this->st($r, 'f1.ver'), 'kurang tanda tangan');
        $this->assertSame(1, $this->unread('opd.bkd@spbe.test', 'Perlu perbaikan berkas'));
        $this->assertSame(1, $this->unread('ids@spbe.test', 'Berkas dikembalikan ke OPD'));

        $this->as('opd.bkd@spbe.test');
        $this->e->cancel($r->fresh(), 'tidak jadi');
        $this->assertSame(1, $this->unread('ids@spbe.test', 'Permohonan dibatalkan'));
        $this->assertSame(1, $this->unread('verifikasi2@spbe.test', 'Permohonan dibatalkan'));
    }

    public function test_tinjau_ulang_memberi_tahu_tim_tujuan(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $this->respondAll($r);
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f2.ver'));
        $this->as('uji.fungsi@spbe.test');
        $this->e->accept($this->st($r, 'uji_fungsi'));
        $this->e->sendBack($this->st($r, 'uji_fungsi'), 'f2.ver', 'manual tidak sesuai');
        $this->assertSame(1, $this->unread('opd.bkd@spbe.test', 'manual tidak sesuai'));
    }

    public function test_catatan_internal_ditandai_internal(): void
    {
        $r = $this->submit('SUB');
        $this->as('verifikasi@spbe.test');
        $this->e->verify($this->st($r, 'f1.ver'), [], 'catatan untuk tim');
        $handover = Activity::where('service_request_id', $r->id)->where('action', 'handover')->first();
        $this->assertTrue($handover->internal);
        $this->assertStringContainsString('catatan untuk tim', $handover->description);
        $this->assertFalse(Activity::where('service_request_id', $r->id)->where('action', 'verified')->first()->internal);
    }

    public function test_aksi_otomatis_dicatat_hanya_bila_sakelar_aktif(): void
    {
        $r = $this->submit('APP');
        $this->finishAppPhase1($r);
        $this->assertSame(1, Activity::where('service_request_id', $r->id)->where('action', 'inventory')->count());

        FeatureSwitch::where('key', 'aksi_inventaris')->first()->update(['status' => 'inactive']);
        $r2 = $this->submit('APP');
        $this->finishAppPhase1($r2);
        $this->assertSame(0, Activity::where('service_request_id', $r2->id)->where('action', 'inventory')->count());
    }
}

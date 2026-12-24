<?php

namespace Tests\Feature\Workflow;

use App\Models\CardInstance;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\Access;
use App\Support\ApplyFormPresenter;
use App\Support\PublicStatus;
use App\Workflow\TicketNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Regresi untuk laporan pemeriksaan kode 23 Des: temuan 1, 2, 3, 5, 6, 8, dan 9. */
class PerbaikanPemeriksaan23DesTest extends WorkflowTestCase
{
    /** Isian pengajuan lengkap, kecuali kebutuhannya. */
    private function apply(string $code, array $items = [])
    {
        $u = $this->as('opd.bkd@spbe.test');
        $form = ApplyFormPresenter::form(Service::where('code', $code)->first(), $u);
        $cards = $files = [];
        foreach ($form['cards'] as $c) {
            foreach ($c['components'] as $x) {
                if ($x['type'] === 'upload') {
                    $files[$c['id']][$x['key']] = UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf');
                } elseif (! in_array($x['type'], ['info', 'template'], true)) {
                    $cards[$c['id']][$x['key']] = $x['type'] === 'date' ? '2026-12-30' : ($x['options'][0] ?? 'Isi');
                }
            }
        }

        return $this->post("/layanan/{$code}/ajukan", ['title' => 'Uji kebutuhan', 'items' => $items, 'cards' => $cards, 'files' => $files]);
    }

    private function subdomainItem(): array
    {
        $g = ApplyFormPresenter::form(Service::where('code', 'SUB')->first())['itemGroups'][0];

        return ['package_item_id' => $g['items'][0]['id'], 'stage_key' => $g['stage_key'], 'data' => collect($g['items'][0]['fields'])->mapWithKeys(fn ($f) => [$f['key'] => $f['options'][0] ?? 'contoh'])->all()];
    }

    public function test_subdomain_tanpa_kebutuhan_ditolak_tanpa_menyisakan_draf(): void
    {
        $before = ServiceRequest::count();
        $this->apply('SUB')->assertSessionHasErrors('items');
        $this->assertSame($before, ServiceRequest::count());
        $this->apply('SUB', [$this->subdomainItem()])->assertSessionHasNoErrors();
        $this->assertSame($before + 1, ServiceRequest::count());
    }

    public function test_kewajiban_memilih_kebutuhan_diatur_per_layanan(): void
    {
        $sub = Service::where('code', 'SUB')->first();
        $this->as('verifikasi@spbe.test');
        $this->put("/penyusun/{$sub->id}/jalur", ['require_items' => false])->assertForbidden();
        $this->as('adminweb@spbe.test');
        $this->put("/penyusun/{$sub->id}/jalur", ['require_items' => false])->assertSessionHasNoErrors();
        $this->assertFalse($sub->fresh()->require_items);
        $this->apply('SUB')->assertSessionHasNoErrors();
        // Layanan tanpa tawaran kebutuhan tidak terkunci walau sakelarnya menyala.
        Service::where('code', 'PSE')->update(['require_items' => true]);
        $this->apply('PSE')->assertSessionHasNoErrors();
    }

    public function test_verifikator_bisa_mewajibkan_berkas_baru(): void
    {
        $r = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->post("/tahap/{$this->st($r, 'f1.ver')->id}/return", ['note' => 'Surat belum ditandatangani', 'require_file' => true])->assertSessionHasNoErrors();
        $ci = CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->where('status', 'open')->firstOrFail();

        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['values' => ['catatan' => 'Sudah']])->assertSessionHasErrors();
        $this->assertSame('open', $ci->fresh()->status);
        $this->post("/kartu/{$ci->id}/respons", ['values' => ['catatan' => 'Sudah'], 'files' => ['berkas' => UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame('responded', $ci->fresh()->status);
    }

    public function test_tanpa_centang_perbaikan_boleh_dijawab_dengan_catatan(): void
    {
        $r = $this->submit('PSE');
        $this->as('verifikasi@spbe.test');
        $this->post("/tahap/{$this->st($r, 'f1.ver')->id}/return", ['note' => 'Jelaskan tujuannya']);
        $ci = CardInstance::where('service_request_id', $r->id)->where('purpose', 'perbaikan')->where('status', 'open')->firstOrFail();
        $this->as('opd.bkd@spbe.test');
        $this->post("/kartu/{$ci->id}/respons", ['values' => ['catatan' => 'Untuk layanan publik']])->assertSessionHasNoErrors();
    }

    public function test_nomor_tiket_bentrok_diulang_sekali_dan_kegagalan_lain_tidak_menyisakan_draf(): void
    {
        $r = $this->submit('PSE');
        $before = ServiceRequest::count();
        $new = fn (string $no) => ServiceRequest::create([...$r->only(['service_id', 'service_version_id', 'opd_id', 'user_id']), 'title' => 'Bersamaan', 'ticket_no' => $no]);
        $tries = 0;
        $made = TicketNumber::transaction(function () use (&$tries, $new, $r) {
            return $new(++$tries === 1 ? $r->ticket_no : 'SPBE-9999-0001');
        });
        $this->assertSame([2, 'SPBE-9999-0001', $before + 1], [$tries, $made->ticket_no, ServiceRequest::count()]);

        try {
            TicketNumber::transaction(function () use ($new) {
                $new('SPBE-9999-0002');
                throw new \RuntimeException('gagal di tengah');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame($before + 1, ServiceRequest::count());
    }

    public function test_status_publik_verifikasi_tidak_bertentangan_dengan_judul(): void
    {
        $d = PublicStatus::data($this->submit('PSE'));
        $ver = collect($d['phases'][0]['steps'])->firstWhere('name', 'Pemeriksaan berkas');
        $this->assertSame(['Berkas sedang diperiksa', 'Sedang diperiksa', 'now'], [$d['heading'], $ver['label'], $ver['state']]);
    }

    public function test_kueri_daftar_tidak_bertambah_per_baris(): void
    {
        $count = function () {
            $this->as('kabid.tik@spbe.test');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/permohonan')->assertOk();

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 6) as $_) {
            $this->submit('SUB');
        }
        $this->assertLessThanOrEqual($few + 3, $count());
    }

    public function test_tim_yang_boleh_ditegur_tetap_sesuai_lingkup(): void
    {
        $r = $this->submit('SUB');
        $r->load('stages.team');
        $names = fn (string $e) => array_column(Access::inquirableTeamsFor(User::where('email', "{$e}@spbe.test")->first(), $r), 'name');
        $this->assertNotEmpty($names('pimpinan'));
        $this->assertNotEmpty($names('koordinator.infra'));
        $this->assertSame([], $names('koordinator.kiuf'));
        $this->assertSame([], $names('infra'));
        $this->assertSame([], $names('opd.bkd'));
    }

    public function test_login_demo_dan_proxy_aman_secara_bawaan(): void
    {
        $load = function (array $env) {
            foreach (['APP_ENV', 'PORTAL_DEMO_LOGIN', 'TRUSTED_PROXIES'] as $k) {
                $old[$k] = [$_ENV[$k] ?? null, $_SERVER[$k] ?? null];
                unset($_ENV[$k], $_SERVER[$k]);
                putenv($k);
                if (isset($env[$k])) {
                    $_ENV[$k] = $_SERVER[$k] = $env[$k];
                }
            }
            $c = require base_path('config/portal.php');
            foreach ($old as $k => [$e, $s]) {
                unset($_ENV[$k], $_SERVER[$k]);
                $e === null ?: $_ENV[$k] = $e;
                $s === null ?: $_SERVER[$k] = $s;
            }

            return $c;
        };
        $this->assertFalse($load(['APP_ENV' => 'local'])['demo_login']);
        $this->assertFalse($load(['APP_ENV' => 'staging', 'PORTAL_DEMO_LOGIN' => 'true'])['demo_login']);
        $this->assertTrue((bool) $load(['APP_ENV' => 'local', 'PORTAL_DEMO_LOGIN' => 'true'])['demo_login']);
        $this->assertStringNotContainsString('*', $load([])['trusted_proxies']);
    }

    public function test_batas_login_tidak_bisa_dilewati_dengan_header_palsu(): void
    {
        config(['portal.trusted_proxies' => '127.0.0.1,::1']);
        (new AppServiceProvider($this->app))->boot();
        $blocked = 0;
        foreach (range(1, 14) as $i) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.9'])->post('/login', ['email' => 'x@x.id', 'password' => 'salah'], ['X-Forwarded-For' => "10.0.0.{$i}"]);
            $blocked += $res->status() === 429 ? 1 : 0;
        }
        $this->assertSame(4, $blocked);
    }
}

<?php

namespace Modules\Api;

use App\Events\IntakeLinked;
use App\Events\Workflow\BerkasReturned;
use App\Events\Workflow\CardShown;
use App\Events\Workflow\ClarificationRequested;
use App\Events\Workflow\PhaseAwaitingOpd;
use App\Events\Workflow\PhaseCompleted;
use App\Events\Workflow\RequestCancelled;
use App\Events\Workflow\RequestRejected;
use App\Events\Workflow\ResultReissued;
use App\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Api\Http\Middleware\EnsureApiKey;
use Modules\Api\Support\Webhooks;

/** Modul Akses API Layanan (docs/21): rute /api/v1 dan kabar webhook ke bot. */
class ApiServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'api';
    }

    protected function bootModule(): void
    {
        $this->app['router']->aliasMiddleware('kunci', EnsureApiKey::class);
        $this->apiRoutes();
        $this->routes();

        $this->listen(BerkasReturned::class, fn ($e) => Webhooks::request($e->request, 'perlu_perbaikan', "Berkas perlu diperbaiki: {$e->note}"));
        $this->listen(CardShown::class, function ($e) {
            if ($e->card->kind === 'request') {
                Webhooks::request($e->request, 'data_diminta', trim("Tim meminta data: {$e->card->title}. ".($e->card->message ?? '')));
            }
        });
        $this->listen(ClarificationRequested::class, fn ($e) => Webhooks::request($e->request, 'data_diminta', "Tim perlu klarifikasi: {$e->note}"));
        $this->listen(PhaseAwaitingOpd::class, fn ($e) => Webhooks::request($e->request, 'data_diminta', "Permohonan bisa dilanjutkan ke bagian berikutnya: {$e->phase['name']}."));
        $this->listen(RequestRejected::class, fn ($e) => Webhooks::request($e->request, 'ditolak', "Permohonan ditolak. Alasan: {$e->reason}"));
        $this->listen(RequestCancelled::class, fn ($e) => Webhooks::request($e->request, 'dibatalkan', "Permohonan dibatalkan. Alasan: {$e->reason}"));
        $this->listen(PhaseCompleted::class, fn ($e) => Webhooks::request($e->request, 'hasil_dikirim', trim('Hasil Anda sudah tersedia. '.($e->result->message ?? ''))));
        $this->listen(ResultReissued::class, fn ($e) => Webhooks::request($e->request, 'hasil_dikirim', trim('Hasil Anda diperbarui. '.($e->result->message ?? ''))));
        $this->listen(IntakeLinked::class, fn ($e) => Webhooks::intake($e->intake, 'siap_dilanjutkan', "Berkas {$e->intake->ticket_no} sudah terhubung ke akun Anda. Login ke portal, periksa isinya, lalu kirim."));

        $this->callAfterResolving(Schedule::class, fn (Schedule $s) => $s->call(fn () => $this->isEnabled() ? Webhooks::flush() : null)->name('webhook-api')->everyMinute()->withoutOverlapping());
    }
}

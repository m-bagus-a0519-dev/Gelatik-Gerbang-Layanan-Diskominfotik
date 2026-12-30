<?php

namespace App\Integration;

use App\Enums\Role;
use App\Events\IntakeLinked;
use App\Models\Activity;
use App\Models\Intake;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Team;
use App\Models\User;
use App\Notifications\PortalNotification;
use App\Support\ApplyFormPresenter;
use App\Workflow\ComponentRules;
use App\Workflow\Definition;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Titipan berkas dari bot: nomor, tautkan ke akun, isi awal formulir, dan pengingat 30 hari (docs/20 §5). */
final class Intakes
{
    public static function nextTicket(): string
    {
        $prefix = 'TB-'.now()->format('ym').'-';
        $last = Intake::where('ticket_no', 'like', $prefix.'%')->max('ticket_no');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, -4)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }

    /** Simpan berkas titipan. @param array<string, array<string, UploadedFile>> $files [kartu => [isian => berkas]] */
    public static function storeFiles(Intake $i, array $files): void
    {
        $rows = [];
        foreach ($files as $card => $set) {
            foreach ($set as $key => $f) {
                $rows[] = ['card' => (string) $card, 'key' => (string) $key, 'path' => $f->store("titipan/{$i->id}"), 'name' => $f->getClientOriginalName(), 'size' => $f->getSize()];
            }
        }
        $i->update(['files' => $rows]);
    }

    public static function notifyTeam(string $title, string $body, string $url = '/titipan', string $tone = 'info'): void
    {
        Notification::send(Team::verification()?->workers()->get() ?? collect(), new PortalNotification($title, $body, $url, $tone, 'Titipan berkas'));
    }

    /** Akun OPD yang mungkin milik pemohon: email sama lebih dulu, lalu akun lain di OPD itu. Manusia yang memilih. */
    public static function candidates(Intake $i): array
    {
        return User::with('opd')->where('role', Role::Opd->value)->where('is_active', true)
            ->where(fn ($q) => $q->where('opd_id', $i->opd_id)->when($i->email, fn ($w) => $w->orWhereRaw('lower(email) = ?', [strtolower($i->email)])))
            ->orderBy('name')->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'opd' => $u->opd?->name,
                'same_email' => $i->email !== null && strcasecmp($u->email, $i->email) === 0, 'same_opd' => $u->opd_id === $i->opd_id])
            ->sortByDesc('same_email')->values()->all();
    }

    public static function link(Intake $i, User $u, User $by): void
    {
        if ($message = $i->service->closedMessage()) {
            throw ValidationException::withMessages(['user_id' => $message]);
        }
        $i->update(['status' => 'dilanjutkan', 'user_id' => $u->id, 'handled_by' => $by->id]);
        Activity::log(null, 'intake_linked', "Titipan {$i->ticket_no} ditautkan ke akun {$u->email}.", true);
        $u->notify(new PortalNotification('Berkas Anda siap dilanjutkan', "Berkas yang Anda kirim lewat bot untuk {$i->service->name} sudah terisi di formulir. Periksa, lalu kirim.", self::formUrl($i), 'info', 'Berkas Anda siap dilanjutkan', $i->service->name, true));
        IntakeLinked::dispatch($i);
    }

    public static function formUrl(Intake $i): string
    {
        return "/layanan/{$i->service->code}/ajukan?titipan={$i->id}";
    }

    /** Titipan milik akun ini yang belum dikirim, untuk layanan itu. */
    public static function forForm(?User $u, Service $s, mixed $id): ?Intake
    {
        return $u && is_numeric($id) ? Intake::where('user_id', $u->id)->where('service_id', $s->id)->whereNull('service_request_id')
            ->where('status', 'dilanjutkan')->find((int) $id) : null;
    }

    /** Titipan yang menunggu dikirim pemiliknya (pita di beranda OPD). */
    public static function waitingFor(User $u): array
    {
        return Intake::with('service')->where('user_id', $u->id)->where('status', 'dilanjutkan')->whereNull('service_request_id')
            ->whereHas('service', fn ($q) => $q->whereNull('deleted_at'))->get()
            ->map(fn (Intake $i) => ['id' => $i->id, 'ticket' => $i->ticket_no, 'service' => $i->service->name, 'url' => self::formUrl($i)])->all();
    }

    /** Isi awal formulir pengajuan; hanya kartu dan isian yang masih ada di versi layanan sekarang. */
    public static function prefill(Intake $i): array
    {
        $def = Definition::of($i->service->activeVersion);
        $cards = collect(ApplyFormPresenter::submissionCards($def, $def->phases()[0]))->keyBy(fn ($c) => (string) $c['id']);
        $keys = fn (string $card, bool $upload) => collect($cards[$card]['components'] ?? [])->reject(fn ($c) => ComponentRules::isDisplay($c))
            ->filter(fn ($c) => ($c['type'] === 'upload') === $upload)->pluck('key')->all();

        return [
            'id' => $i->id, 'ticket' => $i->ticket_no, 'title' => $i->title ?? '', 'items' => $i->items ?? [],
            'cards' => collect($i->responses ?? [])->map(fn ($v, $card) => array_intersect_key((array) $v, array_flip($keys((string) $card, false))))->filter()->all(),
            'files' => collect($i->files ?? [])->filter(fn ($f) => in_array($f['key'], $keys($f['card'], true), true))->groupBy('card')
                ->map(fn ($g) => $g->mapWithKeys(fn ($f) => [$f['key'] => ['name' => $f['name'], 'size' => $f['size']]])->all())->all(),
        ];
    }

    /** Berkas titipan sebagai unggahan biasa, supaya pemeriksaan dan penyimpanannya sama dengan jalur web. */
    public static function upload(Intake $i, string $card, string $key): ?UploadedFile
    {
        $f = collect($i->files ?? [])->first(fn ($f) => $f['card'] === $card && $f['key'] === $key);

        return $f && Storage::exists($f['path']) ? new UploadedFile(Storage::path($f['path']), $f['name'], null, null, true) : null;
    }

    /** Titipan sudah dikirim pemiliknya: kontak chat ikut pindah supaya kabar lewat bot tetap jalan. */
    public static function submitted(Intake $i, ServiceRequest $r): void
    {
        $r->update(['api_key_id' => $i->api_key_id, 'contact_ref' => $i->contact_ref]);
        $i->update(['service_request_id' => $r->id]);
        Activity::log($r, 'from_intake', "Dilanjutkan dari titipan {$i->ticket_no} yang dikirim lewat ".($i->key?->name ?? 'bot').'.');
    }

    /** Ingatkan Tim Verifikasi tentang titipan yang 30 hari belum ditindaklanjuti; tidak ada yang dihapus. */
    public static function remind(): int
    {
        $late = Intake::whereIn('status', Intake::OPEN)->where('created_at', '<=', now()->subDays(30))
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<=', now()->subDays(30)))->get();
        if ($late->isNotEmpty()) {
            self::notifyTeam('Titipan berkas belum ditangani', $late->count().' titipan sudah lebih dari 30 hari: '.$late->take(5)->pluck('ticket_no')->implode(', ').($late->count() > 5 ? ', …' : '').'.', '/titipan', 'warning');
            Intake::whereIn('id', $late->pluck('id'))->update(['reminded_at' => now()]);
        }

        return $late->count();
    }
}

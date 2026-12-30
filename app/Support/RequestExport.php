<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Attachment;
use App\Models\Result;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Ekspor satu permohonan menjadi satu ZIP: ringkasan.html (bisa dicetak ke PDF dari peramban), folder lampiran/
 * berisi berkas OPD, dan folder hasil/ berisi hasil resmi. Isi mengikuti RequestPresenter::detail, jadi hak akses
 * sama persis dengan halaman permohonan: OPD tidak menerima catatan internal, pertanyaan internal, atau catatan serah terima.
 */
class RequestExport
{
    /** @return string path ZIP sementara; pemanggil menghapusnya setelah dikirim. */
    public static function build(ServiceRequest $r, User $u): string
    {
        $data = RequestPresenter::detail($r, $u);
        // Isian rahasia tidak pernah ikut salinan unduhan, juga untuk penerima yang boleh melihatnya di layar.
        $data['cards'] = collect($data['cards'])->map(fn ($c) => ['components' => collect($c['components'])
            ->map(fn ($comp) => ! empty($comp['secret']) ? ['value' => null, 'hidden' => 'restricted'] + $comp : $comp)->all()] + $c)->all();
        $isOpd = $u->role === Role::Opd;
        // Simpan ZIP sementara di storage aplikasi (bukan tempnam/sys_get_temp_dir yang memicu notice di Windows/PHP 8.5).
        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir);
        $zipPath = $dir.DIRECTORY_SEPARATOR.'ekspor-'.$r->id.'-'.Str::random(12).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat berkas ekspor sementara.');
        }

        // Lampiran: nama berkas diberi nomor urut agar tidak bentrok dan urut sesuai kartu.
        $files = [];
        $atts = Attachment::where('service_request_id', $r->id)->orderBy('id')->get()->keyBy('id');
        $n = 0;
        foreach ($data['cards'] as $ci => $card) {
            foreach ($card['components'] as $comp) {
                // Berkas yang berlaku, dan berkas lama yang sudah diganti lewat perbaikan.
                foreach ($comp['type'] === 'upload' ? [$comp['value']['url'] ?? null, $comp['before']['url'] ?? null] : [] as $url) {
                    $a = $url ? $atts[(int) Str::afterLast($url, '/')] ?? null : null;
                    if (! $a || isset($files[$url]) || ! Storage::exists($a->path)) {
                        continue;
                    }
                    $files[$url] = sprintf('lampiran/%02d-%s', ++$n, self::safe($a->original_name));
                    self::addStoredFile($zip, $a->path, $files[$url]);
                }
            }
        }
        if ($r->letter_path && Storage::exists($r->letter_path)) {
            self::addStoredFile($zip, $r->letter_path, $name = 'surat/'.self::safe($r->letter_name));
            $files['surat'] = $name;
        }
        $results = Result::where('service_request_id', $r->id)->whereNotNull('path')->get()->keyBy('id');
        $n = 0;
        foreach ($data['results'] as $res) {
            $x = $results[$res['id']] ?? null;
            if ($x && Storage::exists($x->path)) {
                $name = sprintf('hasil/%02d-%s', ++$n, self::safe($x->original_name));
                self::addStoredFile($zip, $x->path, $name);
                $files["/hasil/{$x->id}"] = $name;
            }
        }

        // Lampiran resmi tim yang sudah ikut hasil; bisa menjadi satu-satunya berkas hasil (docs/28 N3).
        foreach ($r->outputs->where('official', true)->whereNotNull('result_id')->whereNotNull('path') as $o) {
            if (Storage::exists($o->path)) {
                $name = sprintf('hasil/%02d-%s', ++$n, self::safe($o->original_name));
                self::addStoredFile($zip, $o->path, $name);
                $files["/keluaran/{$o->id}"] = $name;
            }
        }

        $zip->addFromString('ringkasan.html', view('export.request', [
            'd' => $data, 'files' => $files, 'isOpd' => $isOpd, 'by' => $u, 'at' => now(),
            'portal' => Branding::data(), 'requestStatus' => $r->statusLabel(),
            'stageLabels' => \App\Models\RequestStage::STATUS_LABELS,
        ])->render());
        $zip->close();

        return $zipPath;
    }

    public static function filename(ServiceRequest $r): string
    {
        return Str::slug($r->ticket_no.' '.Str::limit($r->title, 40, '')).'.zip';
    }

    /** Nama berkas aman untuk ZIP: tanpa folder, tanpa karakter aneh. */
    private static function safe(string $name): string
    {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $base = Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'berkas';

        return $ext ? "{$base}.".Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $ext)) : $base;
    }

    /** Alirkan berkas langsung dari disk lokal agar ekspor lampiran besar tidak memakan RAM PHP. */
    private static function addStoredFile(ZipArchive $zip, string $storagePath, string $entryName): void
    {
        $localPath = Storage::path($storagePath);
        if (is_file($localPath)) {
            $zip->addFile($localPath, $entryName);
        } else {
            $zip->addFromString($entryName, Storage::get($storagePath));
        }
    }
}

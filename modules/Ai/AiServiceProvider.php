<?php

namespace Modules\Ai;

use App\Enums\Capability;
use App\Models\FeatureSwitch;
use App\Models\Service;
use App\Models\ServiceVersion;
use App\Modules\ModuleServiceProvider;

/** Modul M1 (docs/08): Panduan AI dinamis di penyusun layanan lewat rute & slot builder.toolbar / services.index.actions. */
class AiServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'ai';
    }

    protected function bootModule(): void
    {
        $this->routes('routes/web.php');

        $this->slot('builder.toolbar', 'modul::ai/GuideButton', function (array $ctx): ?array {
            $u = $ctx['user'] ?? null;
            $service = $ctx['params']['service'] ?? null;
            $version = $ctx['params']['version'] ?? null;
            if (! $u || ! $u->hasCapability(Capability::Services) || ! $service instanceof Service || ! $version instanceof ServiceVersion) {
                return null;
            }

            return [
                'href' => "/penyusun/{$service->id}/versi/{$version->id}/panduan-ai",
                'label' => 'Panduan AI',
                'title' => 'Panduan untuk AI berisi tim, tugas tim, dan versi ini. Simpan draf dulu agar perubahan terbaru ikut.',
            ];
        });

        $this->slot('services.index.actions', 'modul::ai/GuideButton', function (array $ctx): ?array {
            $u = $ctx['user'] ?? null;
            if (! $u || ! $u->hasCapability(Capability::Services) || ($ctx['path'] ?? '') !== 'penyusun') {
                return null;
            }

            return [
                'href' => '/penyusun/panduan-ai',
                'label' => 'Unduh panduan AI',
                'title' => 'Berisi daftar tim dan tugas tim terkini. Tempel ke AI, lalu impor JSON hasilnya ke draf.',
            ];
        });

        // Asisten AI mengambang di pojok kanan bawah (publik & internal), hanya tampil bila sakelar modul_ai aktif.
        // Bagi pengguna yang login, asisten modul Agen (docs/23) menggantikannya bila menyala.
        $this->slot('floating.assistant', 'modul::ai/AssistantWidget', fn (array $ctx): ?array => ($ctx['user'] ?? null) && FeatureSwitch::enabled('modul_agen') ? null : []);
    }
}

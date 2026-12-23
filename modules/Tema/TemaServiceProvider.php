<?php

namespace Modules\Tema;

use App\Enums\Capability;
use App\Modules\ModuleServiceProvider;

/** Modul Tema (docs/08 M2): halaman pengaturan warna dan sudut. Penerapannya di App\Support\Theme. */
class TemaServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'tema';
    }

    protected function bootModule(): void
    {
        $this->routes();
        $this->menu(['key' => 'tema', 'label' => 'Tema', 'href' => '/admin/tema', 'icon' => 'sparkles', 'group' => 'Sistem', 'capability' => Capability::Branding]);
    }
}

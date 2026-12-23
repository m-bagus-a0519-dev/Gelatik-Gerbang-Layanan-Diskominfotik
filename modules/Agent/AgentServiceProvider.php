<?php

namespace Modules\Agent;

use App\Enums\Capability;
use App\Models\User;
use App\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Agent\Http\Controllers\McpController;
use Modules\Agent\Support\ModelSettings;

/** Modul Akses Agen (docs/23): asisten portal untuk pengguna yang login dan server MCP untuk agen luar. Satu daftar alat, hanya baca. */
class AgentServiceProvider extends ModuleServiceProvider
{
    public function key(): string
    {
        return 'agen';
    }

    protected function bootModule(): void
    {
        $this->routes();
        Route::middleware(['api', 'feature:'.$this->switchKey()])->any('/mcp', McpController::class);

        $this->slot('floating.assistant', 'modul::agent/PortalAssistant', fn (array $ctx): ?array => ($ctx['user'] ?? null) instanceof User ? ['smart' => ModelSettings::configured()] : null);
        $this->slot('admin.api-keys.bottom', 'modul::agent/ModelCard', function (array $ctx): ?array {
            $u = $ctx['user'] ?? null;

            return $u && ($ctx['path'] ?? '') === 'admin/akses-api' && $u->hasCapability(Capability::System) ? ['settings' => ModelSettings::forForm()] : null;
        });
    }
}

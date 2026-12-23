<?php

namespace Modules\Agent\Support;

use App\Integration\ApiKeys;
use App\Models\ServiceRequest;
use Modules\Agent\Tools;
use Modules\Agent\Tools\Tool;
use Modules\Agent\Tools\ToolError;

/** Satu daftar alat untuk asisten portal dan server MCP. Setiap pemanggilan dicatat: alat, kunci, akun, waktu. */
final class Toolbox
{
    /** Urutan tetap supaya daftar alat bisa disimpan sementara oleh klien. */
    public const TOOLS = [
        Tools\SearchServices::class, Tools\ExplainService::class, Tools\SearchRequests::class, Tools\RequestCondition::class,
        Tools\NeedsAttention::class, Tools\OpenPage::class, Tools\ReadRequest::class,
    ];

    /** @return array<string, Tool> */
    public static function for(Caller $c): array
    {
        $out = [];
        foreach (self::TOOLS as $class) {
            $t = new $class;
            if ($t->availableTo($c)) {
                $out[$t->name()] = $t;
            }
        }

        return $out;
    }

    /** @return array{0: array, 1: bool} hasil dan apakah galat */
    public static function call(Caller $c, string $name, array $args): array
    {
        $tool = self::for($c)[$name] ?? null;
        try {
            $result = $tool ? $tool->run($c, $args) : throw new ToolError("Alat {$name} tidak tersedia.");
            $error = false;
        } catch (ToolError $e) {
            $result = ['galat' => $e->getMessage()];
            $error = true;
        }
        $ticket = is_scalar($args['tiket'] ?? null) ? strtoupper(trim((string) $args['tiket'])) : null;
        ApiKeys::record('agen', $name, $c->key, $c->user, ! $error && $ticket ? ServiceRequest::where('ticket_no', $ticket)->value('id') : null,
            $name === 'baca_permohonan' ? $c->contentKey()?->level : null, $error ? 422 : 200);

        return [$result, $error];
    }
}

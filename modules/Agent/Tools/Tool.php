<?php

namespace Modules\Agent\Tools;

use Modules\Agent\Support\Caller;

/**
 * Satu alat baca untuk agen (docs/23 §3). Alat tidak boleh mengubah data: tidak ada WorkflowEngine, update, atau create
 * di folder ini (dijaga tes). Hak akses selalu lewat Caller, bukan ditulis ulang di alat.
 */
abstract class Tool
{
    abstract public function name(): string;

    abstract public function description(): string;

    /** Isian alat dalam bentuk JSON Schema: [nama => [type, description, enum?]]. */
    public function properties(): array
    {
        return [];
    }

    /** @return list<string> */
    public function required(): array
    {
        return [];
    }

    /** Apakah alat ini ditawarkan ke pemanggil itu. */
    public function availableTo(Caller $c): bool
    {
        return true;
    }

    /** @throws ToolError bila tidak bisa dijawab; pesannya dibaca agen */
    abstract public function run(Caller $c, array $args): array;

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => $this->properties() ?: (object) [], 'required' => $this->required(), 'additionalProperties' => false];
    }

    protected static function text(array $args, string $key, int $max = 100): string
    {
        $v = $args[$key] ?? '';

        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max) : '';
    }

    protected static function limit(array $args, int $default = 10, int $max = 30): int
    {
        return is_numeric($args['batas'] ?? null) ? max(1, min($max, (int) $args['batas'])) : $default;
    }

    /** Pola LIKE; tanda % dan _ dari pengguna dicari apa adanya. */
    protected static function like(string $v): string
    {
        return '%'.str_replace(['%', '_'], '', $v).'%';
    }
}

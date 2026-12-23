<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Mengenali cangkang aplikasi (docs/15) dari penanda di User-Agent, mis. "Gelatik-App/1.0 (android)". */
final class NativeShell
{
    public const MARK = 'Gelatik-App/';

    /** @return array{version: string, platform: string}|null */
    public static function from(Request $request): ?array
    {
        return preg_match('#Gelatik-App/([\w.]+) \((android|ios)\)#', (string) $request->userAgent(), $m) ? ['version' => $m[1], 'platform' => $m[2]] : null;
    }
}

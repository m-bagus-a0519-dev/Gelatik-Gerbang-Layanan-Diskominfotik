<?php

namespace App\Http\Controllers;

/** Berkas penghubung domain dan aplikasi pembungkus (docs/15 §3.5). Nilainya dari .env; kosong = 404. */
class NativeShellController extends Controller
{
    public function android()
    {
        $package = config('portal.android_package');
        $prints = array_values(array_filter(array_map('trim', explode(',', (string) config('portal.android_fingerprints')))));
        abort_unless($package && $prints, 404);

        return response()->json([['relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => $package, 'sha256_cert_fingerprints' => $prints]]], 200, [], JSON_UNESCAPED_SLASHES);
    }

    public function ios()
    {
        $app = config('portal.ios_app_id');
        abort_unless($app, 404);

        return response()->json(['applinks' => ['details' => [['appIDs' => [$app],
            'components' => [['/' => '/permohonan/*'], ['/' => '/notifikasi/*'], ['/' => '/beranda']]]]]], 200, [], JSON_UNESCAPED_SLASHES);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Result;
use App\Models\ServiceRequest;
use App\Support\OnBehalf;
use App\Support\RequestLinks;
use Illuminate\Http\Request;

/** Mengelola tautan pemohon tanpa akun: ganti, cabut, dan tulis pesan yang tampil bersama hasilnya. */
class RequestLinkController extends Controller
{
    public function replace(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless(OnBehalf::managesLink($request->user(), $serviceRequest), 403);
        RequestLinks::issue($serviceRequest);
        Activity::log($serviceRequest, 'link_replaced', 'Tautan status untuk pemohon diganti.', true);

        return back()->with('success', 'Tautan baru dibuat. Tautan lama tidak bisa dibuka lagi.');
    }

    public function revoke(Request $request, ServiceRequest $serviceRequest)
    {
        abort_unless(OnBehalf::managesLink($request->user(), $serviceRequest), 403);
        $serviceRequest->link?->update(['revoked_at' => now()]);
        Activity::log($serviceRequest, 'link_revoked', 'Tautan status untuk pemohon dicabut.', true);

        return back()->with('success', 'Tautan dicabut.');
    }

    public function message(Request $request, Result $result)
    {
        abort_unless(OnBehalf::managesLink($request->user(), $result->request), 403);
        $d = $request->validate(['message' => 'nullable|string|max:2000']);
        $result->update(['message' => $d['message'] ?? null]);
        Activity::log($result->request, 'result_message', "Pesan untuk pemohon pada hasil \"{$result->title}\" diperbarui.", true);

        return back()->with('success', 'Pesan disimpan dan tampil di tautan pemohon.');
    }
}

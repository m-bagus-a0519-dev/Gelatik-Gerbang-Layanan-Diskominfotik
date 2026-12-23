<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\FeatureSwitch;
use App\Models\SiteSetting;
use App\Support\StageStats;
use App\Support\WorkingDays;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Halaman superadmin: sakelar fitur dan jejak audit. */
class SystemController extends Controller
{
    public function switches()
    {
        return Inertia::render('Admin/Switches', [
            'switches' => FeatureSwitch::orderBy('group')->orderBy('label')->get(['id', 'key', 'label', 'description', 'status', 'group']),
            'workingDays' => ['stalled_days' => StageStats::defaultStallDays(), 'holidays' => WorkingDays::holidays()],
        ]);
    }

    public function updateSwitch(Request $request, FeatureSwitch $switch)
    {
        $d = $request->validate(['status' => 'required|in:active,inactive,idea']);
        $switch->update($d);
        Activity::log(null, 'switch', "Sakelar \"{$switch->label}\" diubah menjadi {$d['status']}.", true);

        return back()->with('success', 'Sakelar diperbarui.');
    }

    /** Batas tertahan bawaan dan hari libur, dipakai semua beranda dan kabar ke pengawas. */
    public function workingDays(Request $request)
    {
        $d = $request->validate(['stalled_days' => 'required|integer|between:1,90', 'holidays' => 'present|array|max:200', 'holidays.*' => 'date_format:Y-m-d'],
            ['holidays.*.date_format' => 'Tulis tanggal seperti 2027-01-01, satu per baris.']);
        $days = array_values(array_unique($d['holidays']));
        sort($days);
        SiteSetting::putMany(['stalled_days' => (string) $d['stalled_days'], 'hari_libur' => $days ? implode(',', $days) : null]);
        Activity::log(null, 'working_days', "Batas tertahan bawaan {$d['stalled_days']} hari kerja, ".count($days).' hari libur tercatat.', true);

        return back()->with('success', 'Hari kerja disimpan dan langsung berlaku.');
    }

    public function audit(Request $request)
    {
        $q = Activity::with(['user', 'request'])->orderByDesc('id');
        if ($s = $request->input('q')) {
            $q->where('description', 'like', "%{$s}%");
        }

        return Inertia::render('Admin/Audit', [
            'items' => $q->paginate(30)->withQueryString()->through(fn ($a) => [
                'id' => $a->id, 'action' => $a->action, 'description' => $a->description, 'internal' => $a->internal,
                'user' => $a->user?->name, 'role' => $a->user?->unitLabel(), 'created_at' => $a->created_at->toIso8601String(),
                'request' => $a->request ? ['id' => $a->request->id, 'ticket_no' => $a->request->ticket_no] : null,
            ]),
            'filters' => $request->only('q'),
        ]);
    }
}

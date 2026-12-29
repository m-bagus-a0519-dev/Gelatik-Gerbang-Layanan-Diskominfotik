{{-- Ringkasan permohonan untuk ekspor ZIP. Berdiri sendiri (tanpa aset luar) agar bisa dibuka luring dan dicetak ke PDF. --}}
@php
    $r = $d['request'];
    // Waktu ditampilkan dalam WIB dan bahasa Indonesia, apa pun pengaturan aplikasi.
    $fmt = fn ($s) => $s ? \Illuminate\Support\Carbon::parse($s)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j M Y, H.i').' WIB' : '—';
    $val = function ($c) use ($files) {
        $v = $c['value'] ?? null;
        if (isset($c['hidden'])) return '<span class="muted">Rahasia, tidak disertakan</span>';
        if ($c['type'] === 'upload') {
            if (! $v) return '<span class="muted">Belum diunggah</span>';
            $p = $files[$v['url']] ?? null;
            return $p ? '<a href="'.e($p).'">'.e($v['name']).'</a>' : e($v['name']).' <span class="muted">(berkas tidak tersedia)</span>';
        }
        if ($c['type'] === 'toggle' && $v !== null) return $v ? 'Ya' : 'Tidak';
        if ($c['type'] === 'date' && $v) return \Illuminate\Support\Carbon::parse($v)->locale('id')->translatedFormat('j M Y');
        if ($c['type'] === 'number' && $v !== null && $v !== '') return e((string) $v).(isset($c['unit']) ? ' '.e($c['unit']) : '');
        if ($c['type'] === 'url' && $v) return '<a href="'.e($v).'">'.e($v).'</a>';
        if ($v === null || $v === '' || $v === []) return '<span class="muted">—</span>';
        if ($c['type'] === 'table') {
            $cols = $c['columns'] ?? [];
            $head = collect($cols)->map(fn ($col) => '<th>'.e($col['label']).'</th>')->implode('');
            $body = collect($v)->map(fn ($row) => '<tr>'.collect($cols)->map(fn ($col) => '<td>'.e($row[$col['key']] ?? '—').'</td>')->implode('').'</tr>')->implode('');
            return "<table><tr>{$head}</tr>{$body}</table>";
        }
        return nl2br(e(is_array($v) ? implode(', ', $v) : (string) $v));
    };
    $phaseName = collect($d['phases'])->pluck('name', 'key');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $r['ticket_no'] }} — {{ $r['title'] }}</title>
<style>
    :root { --ink: #1e293b; --muted: #64748b; --line: #e2e8f0; --soft: #f8fafc; --brand: #1e3a8a; }
    * { box-sizing: border-box; }
    body { margin: 0; font: 14px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: #fff; }
    main { max-width: 860px; margin: 0 auto; padding: 32px 24px 48px; }
    header { border-bottom: 2px solid var(--brand); padding-bottom: 16px; margin-bottom: 24px; }
    .org { color: var(--muted); font-size: 13px; margin: 0; }
    h1 { font-size: 22px; margin: 6px 0 2px; }
    h2 { font-size: 16px; margin: 28px 0 10px; color: var(--brand); }
    h3 { font-size: 14px; margin: 0 0 6px; }
    .muted { color: var(--muted); }
    .copy { display: inline-block; margin-top: 10px; padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; }
    .copy.opd { background: #ecfdf5; color: #047857; }
    .copy.internal { background: #fff7ed; color: #9a3412; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; vertical-align: top; padding: 7px 10px; border-bottom: 1px solid var(--line); }
    th { font-weight: 600; color: var(--muted); font-size: 12px; background: var(--soft); }
    dl.meta { display: grid; grid-template-columns: 180px 1fr; gap: 4px 16px; margin: 0; }
    dl.meta dt { color: var(--muted); }
    dl.meta dd { margin: 0; }
    .card { border: 1px solid var(--line); border-radius: 10px; padding: 14px 16px; margin-bottom: 12px; break-inside: avoid; }
    .card table td:first-child { width: 38%; color: var(--muted); }
    .tag { font-size: 12px; color: var(--muted); }
    footer { margin-top: 36px; padding-top: 12px; border-top: 1px solid var(--line); font-size: 12px; color: var(--muted); }
    @media print { main { padding: 0; } a { color: inherit; } h2 { break-after: avoid; } }
</style>
</head>
<body>
<main>
<header>
    <p class="org">{{ $portal['name'] }} — {{ $portal['institution'] }}</p>
    <h1>{{ $r['title'] }}</h1>
    <p class="muted" style="margin:0">{{ $r['ticket_no'] }} · {{ $r['service']['name'] }}</p>
    @if ($isOpd)
        <span class="copy opd">Salinan untuk OPD</span>
    @else
        <span class="copy internal">Salinan internal — memuat catatan internal, jangan diteruskan ke OPD</span>
    @endif
</header>

<h2>Ringkasan</h2>
<dl class="meta">
    <dt>Perangkat Daerah</dt><dd>{{ $r['opd']['name'] }}</dd>
    <dt>Diajukan oleh</dt><dd>{{ $r['user'] }}</dd>
    @if ($r['letter'])
        <dt>Surat resmi</dt><dd>{{ $r['letter']['number'] }}, {{ \Illuminate\Support\Carbon::parse($r['letter']['date'])->translatedFormat('j F Y') }}@if (isset($files['surat'])) (<a href="{{ $files['surat'] }}">pindaian</a>)@endif, diinput {{ $r['letter']['entered_by'] }}</dd>
    @endif
    <dt>Status</dt><dd>{{ $requestStatus }} ({{ $r['progress'] }}%)</dd>
    <dt>Diajukan</dt><dd>{{ $fmt($r['submitted_at']) }}</dd>
    @if ($r['completed_at'])<dt>Ditutup</dt><dd>{{ $fmt($r['completed_at']) }}</dd>@endif
    <dt>Bagian alur</dt><dd>{{ collect($d['phases'])->map(fn ($p) => $p['position'].'. '.$p['name'])->implode('; ') }}</dd>
</dl>

<h2>Langkah</h2>
<table>
    <thead><tr><th>Bagian</th><th>Langkah</th><th>Tim</th><th>Status</th><th>Mulai</th><th>Selesai</th></tr></thead>
    <tbody>
    @foreach ($d['stages'] as $s)
        <tr>
            <td>{{ $phaseName[$s['phase']] ?? $s['phase'] }}</td>
            <td>{{ $s['name'] }}@if ($s['optional'] && ! $s['selected']) <span class="tag">(tidak dipilih)</span>@endif</td>
            <td>{{ $s['team']['name'] }}</td>
            <td>{{ $stageLabels[$s['status']] ?? $s['status'] }}</td>
            <td>{{ $fmt($s['started_at']) }}</td>
            <td>{{ $fmt($s['completed_at']) }}</td>
        </tr>
        @if (! $isOpd && $s['handover_note'])
            <tr><td></td><td colspan="5" class="muted">Catatan serah terima (internal): {{ $s['handover_note'] }}</td></tr>
        @endif
    @endforeach
    </tbody>
</table>

@if (count($d['items']))
<h2>Rincian kebutuhan</h2>
@foreach ($d['items'] as $i)
    <div class="card">
        <h3>{{ $i['name'] }} <span class="tag">— {{ $i['package'] }}</span></h3>
        <table>
            @foreach ($i['fields'] as $f)
                <tr><td>{{ $f['label'] }}</td><td>{{ $f['type'] === 'catalog' && $i['catalog'] ? $i['catalog']['name'].' ('.$i['catalog']['app'].')' : (is_array($x = $i['data'][$f['key']] ?? null) ? implode(', ', $x) : ($x ?? '—')) }}</td></tr>
            @endforeach
            @if ($i['decision'])
                <tr><td>Keputusan tim</td><td>{{ ['approved' => 'Disetujui', 'rejected' => 'Tidak disetujui'][$i['decision']] ?? $i['decision'] }}@if ($i['decision_note']) — {{ $i['decision_note'] }}@endif</td></tr>
            @endif
        </table>
    </div>
@endforeach
@endif

<h2>Formulir dan isian</h2>
@forelse ($d['cards'] as $c)
    <div class="card">
        <h3>{{ $c['title'] }}</h3>
        <p class="tag" style="margin:0 0 8px">
            {{ $c['stage'] ? $c['stage']['team'].' · '.$c['stage']['name'] : 'Pengajuan' }}
            @if ($c['responded_at']) · diisi {{ $fmt($c['responded_at']) }}@endif
        </p>
        @if ($c['message'])<p style="margin:0 0 8px">{{ $c['message'] }}</p>@endif
        @if (count($c['components']))
            <table>
                @foreach ($c['components'] as $comp)
                    @if ($comp['type'] === 'heading')
                        <tr><th colspan="2" style="text-align:left">{{ $comp['label'] }}</th></tr>
                    @elseif ($comp['type'] !== 'info')
                        <tr><td>{{ $comp['label'] }}</td><td>{!! $val($comp) !!}</td></tr>
                    @endif
                @endforeach
            </table>
        @endif
    </div>
@empty
    <p class="muted">Tidak ada formulir.</p>
@endforelse

<h2>Hasil akhir</h2>
@forelse ($d['results'] as $res)
    <div class="card">
        <h3>{{ $res['title'] }}</h3>
        <p class="tag" style="margin:0 0 6px">{{ $phaseName[$res['phase']] ?? $res['phase'] }} · dikirim {{ $res['sender'] }}, {{ $fmt($res['created_at']) }}</p>
        @if ($res['download'] && isset($files[$res['download']]))<p style="margin:0"><a href="{{ $files[$res['download']] }}">{{ $res['file'] }}</a></p>@endif
        @if ($res['link'])<p style="margin:0"><a href="{{ $res['link'] }}">{{ $res['link'] }}</a></p>@endif
        @foreach ($res['attachments'] as $o)
            <p style="margin:0">Lampiran: @if ($o['download'] && isset($files[$o['download']]))<a href="{{ $files[$o['download']] }}">{{ $o['label'] }}</a>@elseif ($o['link'])<a href="{{ $o['link'] }}">{{ $o['label'] }}</a>@else{{ $o['label'] }}@endif</p>
        @endforeach
        @if ($res['note'])<p style="margin:6px 0 0">{{ $res['note'] }}</p>@endif
    </div>
@empty
    <p class="muted">Belum ada hasil akhir.</p>
@endforelse

@if (! $isOpd && count($d['inquiries']))
<h2>Pertanyaan internal</h2>
<table>
    <thead><tr><th>Waktu</th><th>Dari</th><th>Pertanyaan</th><th>Jawaban</th></tr></thead>
    <tbody>
    @foreach ($d['inquiries'] as $q)
        <tr><td>{{ $fmt($q['created_at']) }}</td><td>{{ $q['from'] }}@if ($q['team']) → {{ $q['team'] }}@endif</td><td>{{ $q['message'] }}</td><td>{{ $q['answer'] ?? '—' }}@if ($q['answered_by']) <span class="tag">({{ $q['answered_by'] }})</span>@endif</td></tr>
    @endforeach
    </tbody>
</table>
@endif

<h2>Riwayat</h2>
<table>
    <thead><tr><th style="width:150px">Waktu</th><th>Kejadian</th><th style="width:170px">Oleh</th></tr></thead>
    <tbody>
    @foreach ($d['activities'] as $a)
        <tr><td>{{ $fmt($a['created_at']) }}</td><td>{{ $a['description'] }}@if (! $isOpd && $a['internal']) <span class="tag">(internal)</span>@endif</td><td>{{ $a['user'] ?? 'Sistem' }}</td></tr>
    @endforeach
    </tbody>
</table>

<footer>
    Diekspor {{ $fmt($at) }} oleh {{ $by->name }} ({{ $by->role->label() }}).
    Lampiran ada di folder <code>lampiran/</code> dan hasil akhir di folder <code>hasil/</code> di dalam berkas ZIP ini.
</footer>
</main>
</body>
</html>

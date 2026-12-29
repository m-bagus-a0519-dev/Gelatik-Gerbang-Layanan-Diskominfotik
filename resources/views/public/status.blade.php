{{-- Halaman tautan status dan hasil untuk pemohon tanpa akun (docs/20 §6). Tanpa JavaScript agar ringan dan jalan di peramban dalam aplikasi chat. --}}
@php($dot = ['done' => 'bg-emerald-500', 'now' => 'bg-brand-700 ring-4 ring-brand-100', 'wait' => 'bg-gold-400 ring-4 ring-gold-100', 'stopped' => 'bg-rose-500', 'todo' => 'bg-white ring-2 ring-slate-300'])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#13213F">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>Status permohonan · {{ $brand['name'] }}</title>
    <link rel="icon" href="{{ $brand['logo'] ?? '/favicon.svg' }}">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <header class="bg-brand-900 text-white pt-safe">
        <div class="mx-auto flex max-w-xl items-center gap-3 px-5 py-4">
            <img src="{{ $brand['logo'] ?? '/favicon.svg' }}" alt="" class="size-9 rounded-lg">
            <div class="min-w-0">
                <p class="font-bold leading-tight">{{ $brand['name'] }}</p>
                <p class="truncate text-xs text-brand-100">{{ $brand['subtitle'] }}</p>
            </div>
        </div>
    </header>
    <main class="mx-auto max-w-xl space-y-4 px-5 py-6 pb-safe">
        @if (! $d)
            <section class="rounded-2xl border border-line bg-white p-6">
                <h1 class="text-xl font-bold">Tautan tidak berlaku</h1>
                <p class="mt-2 text-[15px] text-muted">Tautan ini salah atau sudah diganti. Minta tautan terbaru ke Tim Verifikasi {{ $brand['institution'] }}.</p>
            </section>
        @else
            <section>
                <p class="text-sm text-muted"><span class="font-semibold tabular-nums text-ink">{{ $d['ticket'] }}</span> · {{ $d['service'] }}</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight">{{ $d['heading'] }}</h1>
                @if ($d['text'])<p class="mt-1 text-[15px] text-muted">{{ $d['text'] }}</p>@endif
            </section>

            @foreach ($d['results'] as $res)
                <section class="rounded-2xl border border-emerald-200 bg-white p-5">
                    <h2 class="font-bold">{{ $res['title'] }}</h2>
                    @if ($res['message'])
                        <div class="mt-3 rounded-xl bg-brand-50 p-4 text-[15px]">
                            <p class="text-xs font-semibold text-brand-700">Pesan dari Tim Verifikasi</p>
                            <p class="mt-1 whitespace-pre-line break-words">{{ $res['message'] }}</p>
                        </div>
                    @endif
                    @if ($res['file'])
                        <form method="post" action="/status/{{ $token }}/hasil/{{ $res['id'] }}" class="mt-4">
                            <button class="w-full rounded-xl bg-gold-400 px-4 py-3 font-bold text-brand-950 hover:bg-gold-300">Unduh hasil</button>
                            <p class="mt-1.5 truncate text-center text-xs text-muted">{{ $res['file'] }}</p>
                        </form>
                    @endif
                    @if ($res['link'])
                        <a href="{{ $res['link'] }}" target="_blank" rel="noopener noreferrer nofollow" class="mt-4 block w-full rounded-xl bg-gold-400 px-4 py-3 text-center font-bold text-brand-950 hover:bg-gold-300">Buka hasil</a>
                    @endif
                    @if (! $res['file'] && ! $res['link'] && ! $res['message'] && ! $res['attachments'])
                        <p class="mt-2 text-[15px] text-muted">Tim Verifikasi akan menghubungi Anda untuk penyerahannya.</p>
                    @endif
                    @if ($res['attachments'])
                        <p class="mt-5 text-xs font-semibold text-muted">Lampiran</p>
                        <ul class="mt-1 divide-y divide-line">
                            @foreach ($res['attachments'] as $a)
                                <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                                    <span class="min-w-0"><b class="block font-semibold">{{ $a['label'] }}</b>@if ($a['file'])<span class="block truncate text-xs text-muted">{{ $a['file'] }}</span>@endif</span>
                                    @if ($a['file'])
                                        <form method="post" action="/status/{{ $token }}/lampiran/{{ $a['id'] }}"><button class="rounded-lg px-3 py-2.5 font-semibold text-brand-700 hover:bg-brand-50">Unduh</button></form>
                                    @elseif ($a['link'])
                                        <a href="{{ $a['link'] }}" target="_blank" rel="noopener noreferrer nofollow" class="rounded-lg px-3 py-2.5 font-semibold text-brand-700 hover:bg-brand-50">Buka</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach

            <section class="rounded-2xl border border-line bg-white p-5">
                <h2 class="font-bold">Perjalanan permohonan</h2>
                <ol class="mt-4 space-y-4">
                    <li class="flex gap-3">
                        <span class="mt-1.5 size-2.5 shrink-0 rounded-full bg-emerald-500"></span>
                        <span class="flex-1 text-[15px] font-semibold">Permohonan diterima</span>
                        <span class="text-sm text-muted">{{ $d['submitted_at']?->translatedFormat('j M Y') }}</span>
                    </li>
                    @foreach ($d['phases'] as $phase)
                        @if ($d['many_phases'])
                            <li class="border-t border-line pt-4 text-xs font-semibold text-muted">{{ $phase['name'] }}@if (! $phase['steps']) <span class="font-normal">(belum dimulai)</span>@endif</li>
                        @endif
                        @foreach ($phase['steps'] as $s)
                            <li class="flex gap-3">
                                <span class="mt-1.5 size-2.5 shrink-0 rounded-full {{ $dot[$s['state']] }}"></span>
                                <span class="min-w-0 flex-1 text-[15px] {{ $s['state'] === 'todo' ? 'text-muted' : 'font-semibold' }}">{{ $s['name'] }}@if ($s['team'])<span class="block text-xs font-normal text-muted">{{ $s['team'] }}</span>@endif</span>
                                <span class="shrink-0 text-right text-sm text-muted">{{ $s['label'] }}</span>
                            </li>
                        @endforeach
                    @endforeach
                </ol>
            </section>
            <p class="text-center text-sm text-muted">Butuh bantuan? Hubungi Tim Verifikasi {{ $brand['institution'] }}.</p>
        @endif
    </main>
</body>
</html>

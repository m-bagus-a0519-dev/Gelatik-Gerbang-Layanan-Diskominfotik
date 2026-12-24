<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ \App\Support\Theme::current()['utama'] }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @php($brand = \App\Support\Branding::data())
    @php($appleIcon = \App\Support\Branding::pwaIconPath('180') ? '/branding/icon/180' : '/icons/icon-192.png')
    <meta name="apple-mobile-web-app-title" content="{{ $brand['name'] }}">
    <title inertia>{{ $brand['name'] }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $appleIcon }}">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1170x2532.png" media="(device-width: 390px) and (device-height: 844px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1179x2556.png" media="(device-width: 393px) and (device-height: 852px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1206x2622.png" media="(device-width: 402px) and (device-height: 874px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1290x2796.png" media="(device-width: 430px) and (device-height: 932px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1320x2868.png" media="(device-width: 440px) and (device-height: 956px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1284x2778.png" media="(device-width: 428px) and (device-height: 926px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1125x2436.png" media="(device-width: 375px) and (device-height: 812px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-1242x2688.png" media="(device-width: 414px) and (device-height: 896px) and (-webkit-device-pixel-ratio: 3)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-828x1792.png" media="(device-width: 414px) and (device-height: 896px) and (-webkit-device-pixel-ratio: 2)">
    <link rel="apple-touch-startup-image" href="/icons/pembuka-750x1334.png" media="(device-width: 375px) and (device-height: 667px) and (-webkit-device-pixel-ratio: 2)">
    <meta name="push-key" content="{{ \App\Push\PushSettings::publicKey() }}">
    @if ($brand['logo'])
        <link rel="icon" href="{{ $brand['logo'] }}">
    @else
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @endif
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    @if ($css = \App\Support\Theme::css())
        <style>{!! $css !!}</style>
    @endif
    @if (config('portal.trial'))
        <style>:root{--uji:calc(28px + env(safe-area-inset-top))}</style>
    @endif
    @inertiaHead
</head>
<body class="antialiased">
    @if (config('portal.trial'))
        <div role="note" class="sticky top-0 z-[45] flex h-[var(--uji)] items-end justify-center bg-amber-300 pb-1 text-center text-sm leading-5 font-semibold text-amber-950">Portal uji, data tidak asli</div>
    @endif
    @inertia
</body>
</html>

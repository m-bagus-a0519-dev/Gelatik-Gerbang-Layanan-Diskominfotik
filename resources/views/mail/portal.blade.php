<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px;background:#f4f6fa;font-family:Arial,Helvetica,sans-serif;color:#16213a;font-size:15px;line-height:1.6">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #e3e7ee;border-radius:14px">
<tr><td style="background:#13213f;color:#ffffff;padding:18px 26px;border-radius:14px 14px 0 0;font-weight:bold">{{ $portal }}</td></tr>
<tr><td style="padding:26px">
<h1 style="margin:0 0 14px;font-size:20px;line-height:1.3">{{ $title }}</h1>
@foreach ($lines as $line)
<p style="margin:0 0 12px">{{ $line }}</p>
@endforeach
@if ($actionUrl)
<p style="margin:22px 0"><a href="{{ $actionUrl }}" style="display:inline-block;background:#f2b33d;color:#0c162b;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:10px">{{ $actionLabel }}</a></p>
<p style="margin:0 0 12px;font-size:13px;color:#5b6478">Bila tombol tidak bisa ditekan, salin alamat ini ke peramban:<br><a href="{{ $actionUrl }}" style="color:#1f3e85;word-break:break-all">{{ $actionUrl }}</a></p>
@endif
@if ($closing)
<p style="margin:18px 0 0;font-size:13px;color:#5b6478">{{ $closing }}</p>
@endif
</td></tr>
<tr><td style="padding:16px 26px;border-top:1px solid #e3e7ee;font-size:12px;color:#5b6478">{{ $institution }}</td></tr>
</table></td></tr></table>
</body>
</html>

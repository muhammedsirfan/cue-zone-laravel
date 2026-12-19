@props([
    'preheader' => null,
    'reason' => null,
    'unsubscribeUrl' => null,
    'sentAt' => null,
])
@php
    use App\Support\Mail\Brand;

    $dir = Brand::direction();
    $color = Brand::color();
    $address = Brand::footerAddress();
    $support = Brand::supportEmail();
@endphp
<!DOCTYPE html>
<html lang="{{ Brand::locale() }}" dir="{{ $dir }}" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ Brand::name() }}</title>
<!--[if mso]>
<noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
<![endif]-->
{{-- The theme is inlined onto each element; only rules an inline style cannot express live here. --}}
<style>
:root { color-scheme: light dark; supported-color-schemes: light dark; }
.content img { max-width: 100% !important; height: auto !important; }
@media only screen and (max-width: 620px) {
    .wrapper-cell { padding: 16px 8px !important; }
    .content-cell { padding: 28px 24px !important; }
    .footer-cell { padding: 20px 16px 8px !important; }
    .button-table { width: 100% !important; }
    .button { display: block !important; }
    .code { font-size: 30px !important; letter-spacing: 6px !important; }
}
@media (prefers-color-scheme: dark) {
    .body, .wrapper { background-color: #1a1a1a !important; }
    .card, .header-cell { background-color: #1c1c1c !important; border-color: #3a3a3a !important; }
    .content, .content p, .content li, .content td { color: #dddddd !important; }
    .content h1, .content h2, .content h3, .content strong { color: #ffffff !important; }
    .muted, .footer, .footer p, .subcopy, .subcopy p { color: #aaaaaa !important; }
    .content a, .footer a, .subcopy a { color: #9ec5fe !important; }
    .content a.button { color: #ffffff !important; }
    .panel-content, .code-box { background-color: #2a2a2a !important; border-color: #4a4a4a !important; }
    .code { color: #ffffff !important; }
    .divider { border-color: #3a3a3a !important; }
    .logo-link { background-color: #ffffff; border-radius: 6px; padding: 6px 12px; }
}
[data-ogsc] .body, [data-ogsc] .wrapper { background-color: #1a1a1a !important; }
[data-ogsc] .card, [data-ogsc] .header-cell { background-color: #1c1c1c !important; }
[data-ogsc] .content, [data-ogsc] .content p { color: #dddddd !important; }
[data-ogsc] .content h1 { color: #ffffff !important; }
[data-ogsc] .muted, [data-ogsc] .footer p { color: #aaaaaa !important; }
[data-ogsc] .code { color: #ffffff !important; }
</style>
</head>
<body class="body" dir="{{ $dir }}">
@if (filled($preheader))
{{-- Inbox preview text; the trailing spacers keep the client from pulling body text in after it. --}}
<div class="preheader" style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; opacity: 0;">{{ $preheader }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
@endif
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" dir="{{ $dir }}">
<tr>
<td class="wrapper-cell" align="center">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" align="center"><tr><td><![endif]-->
<table class="container" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="header-cell" align="center" style="border-top: 4px solid {{ $color }};">
<a href="{{ config('app.url') }}" class="logo-link" target="_blank" rel="noopener">
<img src="{{ Brand::logoUrl() }}" width="160" height="40" alt="{{ Brand::name() }}" class="logo">
</a>
</td>
</tr>
<tr>
<td class="card">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell content">
{!! $slot !!}
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td class="footer-cell footer" align="center">
<p class="footer-brand">{{ Brand::name() }}@if ($address) &middot; {{ $address }}@endif</p>
@if ($support)
<p>{{ __('mail.support', ['email' => $support]) }}</p>
@endif
<p>{{ $reason ?? __('mail.reason.account', ['app' => Brand::name()]) }}</p>
@if (filled($sentAt) || filled($unsubscribeUrl))
<p>
@if (filled($sentAt))
{{ __('mail.sent_at', ['date' => $sentAt]) }}
@endif
@if (filled($sentAt) && filled($unsubscribeUrl))
&middot;
@endif
@if (filled($unsubscribeUrl))
<a href="{{ $unsubscribeUrl }}" target="_blank" rel="noopener">{{ __('mail.unsubscribe') }}</a>
@endif
</p>
@endif
<p class="copyright">{{ __('mail.copyright', ['year' => date('Y'), 'app' => Brand::name()]) }}</p>
</td>
</tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td>
</tr>
</table>
</body>
</html>

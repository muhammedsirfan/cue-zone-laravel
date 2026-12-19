@props([
    'preheader' => null,
    'reason' => null,
    'unsubscribeUrl' => null,
    'sentAt' => null,
])
@php
    use App\Support\Mail\Brand;
@endphp
{{ Brand::name() }}

{!! strip_tags($slot) !!}

--
@if (Brand::footerAddress())
{{ Brand::footerAddress() }}
@endif
@if (Brand::supportEmail())
{{ __('mail.support', ['email' => Brand::supportEmail()]) }}
@endif
{{ $reason ?? __('mail.reason.account', ['app' => Brand::name()]) }}
@if (filled($sentAt))
{{ __('mail.sent_at', ['date' => $sentAt]) }}
@endif
@if (filled($unsubscribeUrl))
{{ __('mail.unsubscribe') }}: {{ $unsubscribeUrl }}
@endif
{{ __('mail.copyright', ['year' => date('Y'), 'app' => Brand::name()]) }}

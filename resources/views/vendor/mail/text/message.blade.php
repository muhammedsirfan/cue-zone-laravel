@props([
    'preheader' => null,
    'reason' => null,
    'unsubscribeUrl' => null,
    'sentAt' => null,
])
<x-mail::layout :preheader="$preheader" :reason="$reason" :unsubscribe-url="$unsubscribeUrl" :sent-at="$sentAt">
{{ $slot }}
@isset($subcopy)

{{ $subcopy }}
@endisset
</x-mail::layout>

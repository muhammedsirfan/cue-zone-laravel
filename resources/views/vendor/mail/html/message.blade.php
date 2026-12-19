@props([
    'preheader' => null,
    'reason' => null,
    'unsubscribeUrl' => null,
    'sentAt' => null,
])
<x-mail::layout :preheader="$preheader" :reason="$reason" :unsubscribe-url="$unsubscribeUrl" :sent-at="$sentAt">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

@isset($subcopy)
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
@endisset
</x-mail::layout>

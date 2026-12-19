{{--
    Campaign email. `$html` is authored in the compose page's rich-text editor by
    an operator holding `create.notifications`, so it is trusted markup rather
    than user input, but it is still the only unescaped value on this page.

    It carries its own images and links, which is why this template has no
    separate image or call-to-action of its own. The layout, rather than the
    message component, wraps it: that one runs the slot through Markdown.
--}}
<x-mail::layout :preheader="Illuminate\Support\Str::limit($text, 90)" :reason="__('mail.reason.campaign', ['app' => App\Support\Mail\Brand::name()])" :unsubscribe-url="$unsubscribeUrl" :sent-at="$sentAt">
{{-- A campaign is written in one language, which need not be the recipient's, so its block sets its own direction. --}}
<div dir="auto">
<h1>{{ $title }}</h1>
<x-mail::rich-text :html="$html" :text="$text" />
</div>
</x-mail::layout>

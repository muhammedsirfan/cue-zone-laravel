@props(['html' => null, 'text' => ''])
@if (filled($html))
{!! $html !!}
@else
<p>{!! nl2br(e($text)) !!}</p>
@endif

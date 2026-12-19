@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php
    $background = $color === 'error' ? '#b42318' : App\Support\Mail\Brand::color();
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table class="button-table" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="button-cell" align="center" bgcolor="{{ $background }}">
<a href="{{ $url }}" class="button button-{{ $color }}" style="background-color: {{ $background }}; border-color: {{ $background }};" target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
<p class="button-fallback muted">{{ __('mail.button_fallback') }}<br><a href="{{ $url }}" class="break-all" target="_blank" rel="noopener">{{ $url }}</a></p>

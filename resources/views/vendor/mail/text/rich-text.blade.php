@props(['html' => null, 'text' => ''])
@if (filled($html))
{{-- Block ends become line breaks first, so paragraphs do not run together once the tags are stripped. --}}
{!! mb_trim(strip_tags(preg_replace('#</(p|div|h[1-6]|li|tr|blockquote)>|<br\s*/?>#i', "$0\n", $html))) !!}
@else
{{ $text }}
@endif

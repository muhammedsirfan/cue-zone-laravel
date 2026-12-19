@props(['code', 'label' => null])
{{ filled($label) ? $label.': ' : '' }}{{ $code }}

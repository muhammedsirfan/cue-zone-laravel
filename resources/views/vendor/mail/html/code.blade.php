@props(['code', 'label' => null])
<table class="code-table" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="code-box" align="center">
@if (filled($label))
<p class="code-label muted">{{ $label }}</p>
@endif
<p class="code" dir="ltr">{{ $code }}</p>
</td>
</tr>
</table>

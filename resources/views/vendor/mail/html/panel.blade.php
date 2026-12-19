<table class="panel" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="border-inline-start: 4px solid {{ App\Support\Mail\Brand::color() }};">
<tr>
<td class="panel-content">
{{ Illuminate\Mail\Markdown::parse($slot) }}
</td>
</tr>
</table>

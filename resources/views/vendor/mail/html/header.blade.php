@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('somaxpert-logo-lone.png') }}" class="logo" alt="{{ trim($slot) }}" style="height: 50px;">
</a>
</td>
</tr>

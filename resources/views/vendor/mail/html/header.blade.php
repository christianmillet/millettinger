@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('images/frambly-logo.png') }}" class="logo" width="150" height="140" alt="{{ trim($slot) }}">
</a>
</td>
</tr>

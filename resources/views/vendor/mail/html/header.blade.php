@props(['url'])
@php
    $brandName = \App\Support\MailBrand::name();
    $brandLogo = \App\Support\MailBrand::logoUrl();
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" target="_blank" rel="noopener" style="display: inline-block; text-decoration: none;">
<img src="{{ $brandLogo }}" alt="{{ $brandName }}" width="183" height="40" style="height: 40px; width: 183px; border: 0; outline: none; text-decoration: none;">
</a>
</td>
</tr>

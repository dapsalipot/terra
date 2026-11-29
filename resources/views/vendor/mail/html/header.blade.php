{{-- Stands in for the framework's header on the mails it writes itself (password reset, address check), to draw our logo. --}}
@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<x-mail.wordmark />
</a>
</td>
</tr>

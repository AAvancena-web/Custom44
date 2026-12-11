<x-mail::message>
# {{ $site->name }} is down

**{{ $site->url }}** has failed {{ $site->consecutive_failures }} checks in a row.

<x-mail::table>
| | |
|:--|:--|
| Problem | {{ $site->last_error ?: 'No response' }} |
| Status code | {{ $site->last_status_code ?? 'none' }} |
| First failed | {{ $site->down_since?->format('D j M Y, g:i a').' ('.config('app.timezone').')' }} |
@if ($site->contact_name || $site->contact_phone || $site->contact_email)
| Client contact | {{ collect([$site->contact_name, $site->contact_phone, $site->contact_email])->filter()->implode(' · ') }} |
@endif
</x-mail::table>

<x-mail::button :url="$siteLink" color="error">
Open in the monitor
</x-mail::button>

You will get another email when it recovers.
</x-mail::message>

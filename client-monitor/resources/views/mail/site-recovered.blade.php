<x-mail::message>
# {{ $site->name }} is back up

**{{ $site->url }}** is responding again (HTTP {{ $site->last_status_code }}{{ $site->last_response_time_ms ? ', '.number_format($site->last_response_time_ms).' ms' : '' }}).

<x-mail::table>
| | |
|:--|:--|
| Down from | {{ $downSince->format('D j M Y, g:i a').' ('.config('app.timezone').')' }} |
| Recovered | {{ now()->format('D j M Y, g:i a').' ('.config('app.timezone').')' }} |
| Downtime | **{{ $downtime }}** |
</x-mail::table>

<x-mail::button :url="$siteLink" color="success">
Open in the monitor
</x-mail::button>
</x-mail::message>

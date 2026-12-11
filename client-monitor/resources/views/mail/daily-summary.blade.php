<x-mail::message>
# Daily website summary

<x-mail::table>
| Sites | Up | Down | Not checked yet | Paused | No website |
|:-:|:-:|:-:|:-:|:-:|:-:|
| {{ $counts['total'] }} | {{ $counts['up'] }} | **{{ $counts['down'] }}** | {{ $counts['pending'] }} | {{ $counts['paused'] }} | {{ $counts['no_website'] }} |
</x-mail::table>

Uptime, last 24 hours: **{{ $uptime24h !== null ? $uptime24h.'%' : 'no data' }}** · last 30 days: **{{ $uptime30d !== null ? $uptime30d.'%' : 'no data' }}** · average response (24h): **{{ $avgResponse !== null ? number_format($avgResponse).' ms' : 'no data' }}**

## Down right now
@if ($downSites->isEmpty())
None. All monitored sites are responding.
@else
<x-mail::table>
| Site | Down since | Problem |
|:--|:--|:--|
@foreach ($downSites as $site)
| {{ $site->name }} ({{ $site->displayUrl() }}) | {{ $site->down_since?->format('j M, g:i a') }} ({{ $site->down_since?->diffForHumans(null, true) }}) | {{ \Illuminate\Support\Str::limit($site->last_error, 80) }} |
@endforeach
</x-mail::table>
@endif

@if ($pendingSites->isNotEmpty())
Not checked yet: {{ $pendingSites->pluck('name')->implode(', ') }}.
@endif

## SSL certificates expiring within {{ config('monitor.ssl_warning_days') }} days
@if ($sslSites->isEmpty())
None.
@else
<x-mail::table>
| Site | Expires | Days left |
|:--|:--|--:|
@foreach ($sslSites as $site)
| {{ $site->name }} | {{ $site->ssl_expires_at->format('j M Y') }} | {{ $site->sslDaysLeft() < 0 ? 'EXPIRED' : $site->sslDaysLeft() }} |
@endforeach
</x-mail::table>
@endif

## Slowest sites (average, last 24 hours)
@if ($slowSites->isEmpty())
No data yet.
@else
<x-mail::table>
| Site | Average response |
|:--|--:|
@foreach ($slowSites as $site)
| {{ $site->name }} | {{ $site->avg_response_ms >= $slowThreshold ? '**'.number_format($site->avg_response_ms).' ms**' : number_format($site->avg_response_ms).' ms' }} |
@endforeach
</x-mail::table>
@endif

<x-mail::button :url="$dashboardLink">
Open the monitor
</x-mail::button>
</x-mail::message>

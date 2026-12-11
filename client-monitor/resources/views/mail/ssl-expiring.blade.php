<x-mail::message>
# SSL certificates expiring soon

These certificates expire within {{ config('monitor.ssl_warning_days') }} days. Most hosts renew automatically; check any that are still listed tomorrow.

<x-mail::table>
| Site | Expires | Days left | Issuer |
|:--|:--|--:|:--|
@foreach ($sites as $site)
| {{ $site->name }} ({{ $site->host() }}) | {{ $site->ssl_expires_at->format('j M Y') }} | {{ $site->sslDaysLeft() < 0 ? 'EXPIRED' : $site->sslDaysLeft() }} | {{ $site->ssl_issuer ?? '—' }} |
@endforeach
</x-mail::table>

<x-mail::button :url="$dashboardLink">
Open the monitor
</x-mail::button>
</x-mail::message>

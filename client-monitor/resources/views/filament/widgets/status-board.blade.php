<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Status board</x-slot>
        <x-slot name="description">Every client website. Down sites first. Refreshes every minute.</x-slot>
        <x-slot name="headerEnd">
            <div class="sb-legend">
                @foreach ($statuses as $status)
                    @if ($counts[$status->value] ?? 0)
                        <span class="sb-legend-item"><span class="sb-dot sb-{{ $status->value }}"></span>{{ $status->getLabel() }} <strong>{{ $counts[$status->value] }}</strong></span>
                    @endif
                @endforeach
            </div>
        </x-slot>

        <div wire:poll.60s class="sb-grid">
            @forelse ($sites as $site)
                @php
                    $sub = match ($site->status) {
                        \App\Enums\SiteStatus::Down => 'Down '.($site->down_since?->diffForHumans(null, true) ?? ''),
                        \App\Enums\SiteStatus::Up => $site->last_response_time_ms !== null ? number_format($site->last_response_time_ms).' ms' : 'Up',
                        default => $site->status->getLabel(),
                    };
                    $slow = $site->status === \App\Enums\SiteStatus::Up && $site->last_response_time_ms >= $slowMs;
                    $tip = $site->name.' · '.($site->displayUrl() ?? 'No website yet').($site->last_error && $site->status !== \App\Enums\SiteStatus::Up ? ' · '.$site->last_error : '').($site->last_checked_at ? ' · checked '.$site->last_checked_at->diffForHumans() : '');
                @endphp
                <a href="{{ $linkFor($site) }}" class="sb-chip sb-{{ $site->status->value }}" title="{{ $tip }}">
                    <span class="sb-dot sb-{{ $site->status->value }}"></span>
                    <span class="sb-text">
                        <span class="sb-name">{{ $site->name }}</span>
                        <span class="sb-sub @if ($slow) sb-slow @endif">{{ $sub }}</span>
                    </span>
                </a>
            @empty
                <p class="sb-empty">No sites yet.</p>
            @endforelse
        </div>
    </x-filament::section>

    <style>
        .sb-grid { display: grid; gap: .5rem; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); }
        .sb-chip { display: flex; align-items: center; gap: .6rem; padding: .55rem .75rem; border-radius: .6rem; border: 1px solid rgba(var(--gray-200), 1); background: rgba(var(--gray-50), 1); transition: transform .1s, box-shadow .1s; min-width: 0; }
        .sb-chip:hover { transform: translateY(-1px); box-shadow: 0 2px 8px rgba(0,0,0,.08); }
        .sb-chip.sb-up { border-color: rgba(var(--success-200), 1); background: rgba(var(--success-50), 1); }
        .sb-chip.sb-down { border-color: rgba(var(--danger-400), 1); background: rgba(var(--danger-100), 1); }
        .sb-chip.sb-pending { border-color: rgba(var(--warning-200), 1); background: rgba(var(--warning-50), 1); }
        .sb-chip.sb-paused, .sb-chip.sb-no_website { opacity: .7; }
        .sb-dot { flex: none; width: .65rem; height: .65rem; border-radius: 999px; background: rgba(var(--gray-400), 1); display: inline-block; }
        .sb-dot.sb-up { background: rgba(var(--success-500), 1); }
        .sb-dot.sb-down { background: rgba(var(--danger-600), 1); box-shadow: 0 0 0 3px rgba(var(--danger-500), .25); animation: sb-pulse 1.6s infinite; }
        .sb-dot.sb-pending { background: rgba(var(--warning-500), 1); }
        .sb-text { display: flex; flex-direction: column; min-width: 0; }
        .sb-name { font-size: .85rem; font-weight: 600; line-height: 1.2; color: rgba(var(--gray-900), 1); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sb-sub { font-size: .72rem; color: rgba(var(--gray-500), 1); }
        .sb-down .sb-sub { color: rgba(var(--danger-700), 1); font-weight: 600; }
        .sb-sub.sb-slow { color: rgba(var(--warning-700), 1); font-weight: 600; }
        .sb-legend { display: flex; flex-wrap: wrap; gap: .9rem; font-size: .8rem; color: rgba(var(--gray-600), 1); }
        .sb-legend-item { display: inline-flex; align-items: center; gap: .35rem; }
        .sb-legend .sb-dot { animation: none; box-shadow: none; }
        .sb-empty { color: rgba(var(--gray-500), 1); }
        .dark .sb-chip { border-color: rgba(var(--gray-700), 1); background: rgba(var(--gray-800), 1); }
        .dark .sb-chip.sb-up { border-color: rgba(var(--success-800), 1); background: rgba(var(--success-950), .5); }
        .dark .sb-chip.sb-down { border-color: rgba(var(--danger-600), 1); background: rgba(var(--danger-950), .8); }
        .dark .sb-chip.sb-pending { border-color: rgba(var(--warning-800), 1); background: rgba(var(--warning-950), .5); }
        .dark .sb-name { color: rgba(var(--gray-100), 1); }
        .dark .sb-sub { color: rgba(var(--gray-400), 1); }
        .dark .sb-down .sb-sub { color: rgba(var(--danger-300), 1); }
        .dark .sb-sub.sb-slow { color: rgba(var(--warning-400), 1); }
        .dark .sb-legend { color: rgba(var(--gray-300), 1); }
        @keyframes sb-pulse { 50% { box-shadow: 0 0 0 6px rgba(var(--danger-500), 0); } }
    </style>
</x-filament-widgets::widget>

<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\SiteResource;
use App\Services\MonitorStats;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class StatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected static ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $stats = app(MonitorStats::class);
        $c = $stats->counts();
        $uptime = $stats->uptimePercent(30);
        $avg = $stats->averageResponseMs(24);
        $withWebsite = $c['total'] - $c['no_website'];

        return [
            Stat::make('Total sites', $c['total'])
                ->description(collect([
                    ($c['total'] - $c['paused'] - $c['no_website']).' monitored',
                    $c['paused'] ? $c['paused'].' paused' : null,
                    $c['no_website'] ? $c['no_website'].' no website' : null,
                ])->filter()->implode(' · '))
                ->icon('heroicon-o-globe-alt')
                ->url(SiteResource::getUrl('index')),
            Stat::make('Up', $c['up'])
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->description('Responding normally')
                ->url($this->filtered('status', 'up')),
            Stat::make('Down', $c['down'])
                ->icon('heroicon-o-x-circle')
                ->color($c['down'] > 0 ? 'danger' : 'success')
                ->description($c['down'] > 0 ? 'Needs attention' : 'All clear')
                ->descriptionIcon($c['down'] > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check')
                ->url($this->filtered('status', 'down')),
            Stat::make('Not checked yet', $c['pending'])
                ->icon('heroicon-o-clock')
                ->color($c['pending'] > 0 ? 'warning' : 'gray')
                ->description('Waiting for the first check')
                ->url($this->filtered('status', 'pending')),
            Stat::make('SSL expiring soon', $c['ssl_expiring'])
                ->icon('heroicon-o-lock-closed')
                ->color($c['ssl_expiring'] > 0 ? 'warning' : 'success')
                ->description('Within '.config('monitor.ssl_warning_days').' days')
                ->url(SiteResource::getUrl('index', ['tableFilters[ssl_expiring][isActive]' => 'true'])),
            Stat::make('SEO optimised', $c['seo_optimised'])
                ->icon('heroicon-o-sparkles')
                ->description("of {$withWebsite} websites")
                ->url($this->filtered('seo_status', 'optimised')),
            Stat::make('Uptime (30 days)', $uptime === null ? '—' : Number::format($uptime, maxPrecision: 2).'%')
                ->icon('heroicon-o-signal')
                ->color($uptime === null ? 'gray' : ($uptime >= 99.5 ? 'success' : ($uptime >= 98 ? 'warning' : 'danger')))
                ->description('All checks, all sites'),
            Stat::make('Avg response time', $avg === null ? '—' : Number::format($avg).' ms')
                ->icon('heroicon-o-bolt')
                ->color($avg !== null && $avg >= config('monitor.slow_threshold_ms') ? 'warning' : 'gray')
                ->description('Successful checks, last 24 hours'),
        ];
    }

    private function filtered(string $filter, string $value): string
    {
        return SiteResource::getUrl('index', ["tableFilters[{$filter}][values][0]" => $value]);
    }
}

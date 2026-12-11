<?php

namespace App\Services;

use App\Enums\SeoStatus;
use App\Enums\SiteStatus;
use App\Models\Site;
use App\Models\SiteCheck;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Numbers shared by the dashboard and the daily summary email. */
class MonitorStats
{
    /** @return array<string, int> */
    public function counts(): array
    {
        $byStatus = Site::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'total' => (int) $byStatus->sum(),
            'up' => (int) ($byStatus[SiteStatus::Up->value] ?? 0),
            'down' => (int) ($byStatus[SiteStatus::Down->value] ?? 0),
            'pending' => (int) ($byStatus[SiteStatus::Pending->value] ?? 0),
            'paused' => (int) ($byStatus[SiteStatus::Paused->value] ?? 0),
            'no_website' => (int) ($byStatus[SiteStatus::NoWebsite->value] ?? 0),
            'ssl_expiring' => Site::sslExpiringSoon()->count(),
            'seo_optimised' => Site::where('seo_status', SeoStatus::Optimised)->count(),
        ];
    }

    /** Share of successful checks over the last N days, or null with no data. */
    public function uptimePercent(int $days = 30, ?int $siteId = null): ?float
    {
        $row = SiteCheck::query()
            ->where('checked_at', '>=', now()->subDays($days))
            ->when($siteId, fn (Builder $q) => $q->where('site_id', $siteId))
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN is_up THEN 1 ELSE 0 END) as up')
            ->first();

        if (! $row || ! $row->total) {
            return null;
        }

        return round($row->up / $row->total * 100, 2);
    }

    /** Average response time (ms) of successful checks over the last N hours. */
    public function averageResponseMs(int $hours = 24): ?int
    {
        $avg = SiteCheck::query()
            ->where('checked_at', '>=', now()->subHours($hours))
            ->where('is_up', true)
            ->whereNotNull('response_time_ms')
            ->avg('response_time_ms');

        return $avg === null ? null : (int) round($avg);
    }

    /**
     * Monitored sites ordered by average response time over the last N days.
     * The average is available as $site->avg_response_ms.
     *
     * @return Collection<int, Site>
     */
    public function slowestSites(int $limit = 10, int $days = 7): Collection
    {
        return $this->slowestSitesQuery($days)->limit($limit)->get();
    }

    public function slowestSitesQuery(int $days = 7): Builder
    {
        $recentSuccessful = fn (Builder $q) => $q
            ->where('checked_at', '>=', now()->subDays($days))
            ->where('is_up', true)
            ->whereNotNull('response_time_ms');

        return Site::query()
            ->monitored()
            ->whereHas('checks', $recentSuccessful)
            ->withAvg(['checks as avg_response_ms' => $recentSuccessful], 'response_time_ms')
            ->orderByDesc('avg_response_ms');
    }
}

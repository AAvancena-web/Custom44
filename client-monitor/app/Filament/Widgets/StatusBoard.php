<?php

namespace App\Filament\Widgets;

use App\Enums\SiteStatus;
use App\Filament\Resources\SiteResource;
use App\Models\Site;
use Filament\Widgets\Widget;

/** Every site as a coloured chip, down sites first. Refreshes every 60s. */
class StatusBoard extends Widget
{
    protected static string $view = 'filament.widgets.status-board';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $sites = Site::query()->problemsFirst()->get();

        return [
            'sites' => $sites,
            'counts' => $sites->countBy(fn (Site $s) => $s->status->value),
            'statuses' => SiteStatus::cases(),
            'slowMs' => config('monitor.slow_threshold_ms'),
            'linkFor' => fn (Site $site) => SiteResource::getUrl('view', ['record' => $site]),
        ];
    }
}

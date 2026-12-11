<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\SlowestSites;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\StatusBoard;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Air traffic control';

    protected static ?string $navigationLabel = 'Dashboard';

    public function getWidgets(): array
    {
        return [
            StatsOverview::class,
            StatusBoard::class,
            SlowestSites::class,
        ];
    }

    public function getColumns(): int|string|array
    {
        return 1;
    }
}

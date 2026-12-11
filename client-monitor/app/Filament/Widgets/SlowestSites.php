<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\SiteResource;
use App\Models\Site;
use App\Services\MonitorStats;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Number;

/** Starting point for the speed-improvement work. */
class SlowestSites extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Slowest sites';

    public function table(Table $table): Table
    {
        $slow = config('monitor.slow_threshold_ms');

        return $table
            ->description('Average response time of successful checks over the last 7 days. A starting point for speed work.')
            ->query(fn () => app(MonitorStats::class)->slowestSitesQuery(7)->limit(10))
            ->paginated(false)
            ->poll('60s')
            ->recordUrl(fn (Site $record) => SiteResource::getUrl('view', ['record' => $record]))
            ->columns([
                Tables\Columns\TextColumn::make('index')->label('#')->rowIndex(),
                Tables\Columns\TextColumn::make('name')->weight('medium'),
                Tables\Columns\TextColumn::make('url')
                    ->label('Website')
                    ->formatStateUsing(fn (Site $record) => $record->displayUrl())
                    ->color('gray'),
                Tables\Columns\TextColumn::make('avg_response_ms')
                    ->label('7-day average')
                    ->formatStateUsing(fn ($state) => Number::format((int) round($state)).' ms')
                    ->color(fn ($state) => $state >= $slow ? 'danger' : ($state >= $slow / 2 ? 'warning' : 'success'))
                    ->weight('bold')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('last_response_time_ms')
                    ->label('Last check')
                    ->formatStateUsing(fn ($state) => Number::format($state).' ms')
                    ->alignEnd()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->emptyStateHeading('No response times yet')
            ->emptyStateDescription('They appear after the first checks have run.')
            ->emptyStateIcon('heroicon-o-bolt');
    }
}

<?php

namespace App\Filament\Resources\SiteResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

/** Read-only check history for a site, newest first. */
class ChecksRelationManager extends RelationManager
{
    protected static string $relationship = 'checks';

    protected static ?string $title = 'Check history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('checked_at', 'desc')
            ->poll('60s')
            ->columns([
                Tables\Columns\TextColumn::make('checked_at')
                    ->label('Checked')
                    ->dateTime('D j M Y, g:i:s a')
                    ->sortable(),
                Tables\Columns\IconColumn::make('is_up')
                    ->label('Result')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle'),
                Tables\Columns\TextColumn::make('status_code')->label('Code')->placeholder('—'),
                Tables\Columns\TextColumn::make('response_time_ms')
                    ->label('Response')
                    ->formatStateUsing(fn ($state) => Number::format($state).' ms')
                    ->color(fn ($state) => $state >= config('monitor.slow_threshold_ms') ? 'warning' : null)
                    ->sortable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('error')->wrap()->color('danger')->placeholder(''),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_up')
                    ->label('Result')
                    ->trueLabel('Up only')
                    ->falseLabel('Failed only'),
                Tables\Filters\Filter::make('last_24h')
                    ->label('Last 24 hours')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->where('checked_at', '>=', now()->subDay())),
            ]);
    }
}

<?php

namespace App\Filament\Resources;

use App\Enums\SeoStatus;
use App\Enums\SiteStatus;
use App\Filament\Resources\SiteResource\Pages;
use App\Filament\Resources\SiteResource\RelationManagers\ChecksRelationManager;
use App\Models\Site;
use App\Services\CheckResult;
use App\Services\MonitorStats;
use App\Services\SiteChecker;
use App\Services\SslChecker;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Number;

class SiteResource extends Resource
{
    protected static ?string $model = Site::class;

    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'url', 'contact_name'];
    }

    public static function getNavigationBadge(): ?string
    {
        $down = Site::where('status', SiteStatus::Down)->count();

        return $down > 0 ? "{$down} down" : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Form $form): Form
    {
        $adminOnly = fn (): bool => ! auth()->user()?->isAdmin();

        return $form->schema([
            Forms\Components\Section::make('Website')
                ->description(fn () => auth()->user()?->isAdmin() ? null : 'Only admins can change the name, URL and monitoring.')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('Client name')
                        ->required()
                        ->maxLength(255)
                        ->disabled($adminOnly),
                    Forms\Components\TextInput::make('url')
                        ->label('Website URL')
                        ->url()
                        ->maxLength(500)
                        ->placeholder('https://example.com.au')
                        ->helperText('Leave blank if the client has no website yet.')
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Set $set) {
                            $state = trim((string) $state);
                            if ($state !== '' && ! preg_match('#^https?://#i', $state)) {
                                $set('url', 'https://'.$state);
                            }
                        })
                        ->disabled($adminOnly),
                    Forms\Components\Toggle::make('is_active')
                        ->label('Monitoring on')
                        ->helperText('Switch off to pause checks and alerts for this site.')
                        ->default(true)
                        ->disabled($adminOnly),
                ]),
            Forms\Components\Section::make('SEO')
                ->schema([
                    Forms\Components\ToggleButtons::make('seo_status')
                        ->label('SEO status')
                        ->options(SeoStatus::class)
                        ->default(SeoStatus::NotReviewed)
                        ->inline()
                        ->required(),
                ]),
            Forms\Components\Section::make('Main contact')
                ->columns(3)
                ->schema([
                    Forms\Components\TextInput::make('contact_name')->label('Name')->maxLength(255),
                    Forms\Components\TextInput::make('contact_email')->label('Email')->email()->maxLength(255),
                    Forms\Components\TextInput::make('contact_phone')->label('Phone')->tel()->maxLength(50),
                ]),
            Forms\Components\Section::make('Notes')
                ->schema([
                    Forms\Components\Textarea::make('notes')->hiddenLabel()->rows(5)->maxLength(65000),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Status')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('status')->badge(),
                    Infolists\Components\TextEntry::make('url')
                        ->label('Website')
                        ->formatStateUsing(fn (Site $record) => $record->displayUrl())
                        ->url(fn (Site $record) => $record->url, shouldOpenInNewTab: true)
                        ->color('primary')
                        ->placeholder('No website yet'),
                    Infolists\Components\TextEntry::make('last_checked_at')
                        ->label('Last checked')
                        ->since()
                        ->tooltip(fn (Site $record) => $record->last_checked_at?->format('j M Y, g:i:s a'))
                        ->placeholder('Never'),
                    Infolists\Components\TextEntry::make('last_response_time_ms')
                        ->label('Response time')
                        ->formatStateUsing(fn ($state) => Number::format($state).' ms')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('last_status_code')->label('Status code')->placeholder('—'),
                    Infolists\Components\TextEntry::make('down_since')
                        ->label('Down since')
                        ->dateTime('j M Y, g:i a')
                        ->visible(fn (Site $record) => $record->status === SiteStatus::Down),
                    Infolists\Components\TextEntry::make('consecutive_failures')
                        ->label('Failed rounds in a row')
                        ->visible(fn (Site $record) => $record->consecutive_failures > 0),
                    Infolists\Components\TextEntry::make('uptime_30d')
                        ->label('Uptime (30 days)')
                        ->state(fn (Site $record) => app(MonitorStats::class)->uptimePercent(30, $record->id))
                        ->formatStateUsing(fn ($state) => $state.'%')
                        ->placeholder('No data yet'),
                    Infolists\Components\TextEntry::make('last_error')
                        ->label('Last error')
                        ->color('danger')
                        ->columnSpanFull()
                        ->visible(fn (Site $record) => filled($record->last_error)),
                ]),
            Infolists\Components\Section::make('SSL certificate')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('ssl_expires_at')
                        ->label('Expires')
                        ->date('j M Y')
                        ->color(fn (Site $record) => self::sslColor($record))
                        ->helperText(fn (Site $record) => $record->sslDaysLeft() !== null ? self::sslDaysText($record) : null)
                        ->placeholder('Not read yet'),
                    Infolists\Components\TextEntry::make('ssl_issuer')->label('Issuer')->placeholder('—'),
                    Infolists\Components\TextEntry::make('ssl_checked_at')->label('Last read')->since()->placeholder('Never'),
                    Infolists\Components\TextEntry::make('ssl_error')
                        ->label('Problem')
                        ->color('danger')
                        ->visible(fn (Site $record) => filled($record->ssl_error)),
                ]),
            Infolists\Components\Section::make('SEO and contact')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('seo_status')->label('SEO status')->badge(),
                    Infolists\Components\TextEntry::make('contact_name')->label('Contact')->placeholder('—'),
                    Infolists\Components\TextEntry::make('contact_email')
                        ->label('Email')
                        ->url(fn (Site $record) => $record->contact_email ? 'mailto:'.$record->contact_email : null)
                        ->copyable()
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('contact_phone')
                        ->label('Phone')
                        ->url(fn (Site $record) => $record->contact_phone ? 'tel:'.preg_replace('/[^\d+]/', '', $record->contact_phone) : null)
                        ->copyable()
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('notes')
                        ->columnSpanFull()
                        ->markdown()
                        ->placeholder('No notes'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->problemsFirst())
            ->poll('60s')
            ->striped()
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(100)
            ->columns([
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->tooltip(fn (Site $record) => $record->status === SiteStatus::Up ? null : $record->last_error)
                    ->sortable(query: fn (Builder $query, string $direction) => $direction === 'asc'
                        ? $query->problemsFirst()
                        : $query->orderByRaw("CASE status WHEN 'down' THEN 0 WHEN 'pending' THEN 1 WHEN 'up' THEN 2 WHEN 'paused' THEN 3 ELSE 4 END DESC")),
                Tables\Columns\TextColumn::make('name')
                    ->searchable(['name', 'url'])
                    ->sortable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (Site $record) => $record->displayUrl() ?? 'No website yet')
                    ->extraAttributes(['class' => 'cm-site-name']),
                Tables\Columns\IconColumn::make('url')
                    ->label('Website')
                    ->icon(fn (?string $state) => $state ? 'heroicon-o-arrow-top-right-on-square' : 'heroicon-o-minus')
                    ->color(fn (?string $state) => $state ? 'primary' : 'gray')
                    ->url(fn (Site $record) => $record->url, shouldOpenInNewTab: true)
                    ->tooltip(fn (Site $record) => $record->url ? 'Open '.$record->displayUrl() : 'No website yet')
                    ->alignCenter(),
                Tables\Columns\TextColumn::make('last_checked_at')
                    ->label('Checked')
                    ->since()
                    ->tooltip(fn (Site $record) => $record->last_checked_at?->format('j M Y, g:i:s a'))
                    ->sortable()
                    ->placeholder('Never'),
                Tables\Columns\TextColumn::make('last_response_time_ms')
                    ->label('Response')
                    ->formatStateUsing(fn ($state) => Number::format($state).' ms')
                    ->color(fn ($state) => $state >= config('monitor.slow_threshold_ms') ? 'warning' : null)
                    ->alignEnd()
                    ->sortable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('ssl_expires_at')
                    ->label('SSL expires')
                    ->date('j M Y')
                    ->color(fn (Site $record) => self::sslColor($record))
                    ->tooltip(fn (Site $record) => $record->ssl_error ?: ($record->ssl_expires_at ? self::sslDaysText($record).($record->ssl_issuer ? ' · '.$record->ssl_issuer : '') : null))
                    ->sortable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('seo_status')
                    ->label('SEO')
                    ->badge()
                    ->sortable(),
                Tables\Columns\TextColumn::make('contact_name')
                    ->label('Contact')
                    ->searchable(['contact_name', 'contact_email', 'contact_phone'])
                    ->description(fn (Site $record) => $record->contact_phone ?: $record->contact_email)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(SiteStatus::class)
                    ->multiple(),
                Tables\Filters\SelectFilter::make('seo_status')
                    ->label('SEO status')
                    ->options(SeoStatus::class)
                    ->multiple(),
                Tables\Filters\Filter::make('ssl_expiring')
                    ->label('SSL expiring soon')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->sslExpiringSoon()),
            ])
            ->actions([
                self::checkNowAction()->iconButton()->tooltip('Check now'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('checkNow')
                    ->label('Check now')
                    ->icon('heroicon-m-arrow-path')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        @set_time_limit(300);
                        $results = app(SiteChecker::class)->check($records);

                        if ($results->isEmpty()) {
                            Notification::make()->title('None of the selected sites are monitored')->warning()->send();

                            return;
                        }

                        $failing = $results->reject(fn (CheckResult $r) => $r->isUp)->count();

                        Notification::make()
                            ->title("Checked {$results->count()} sites")
                            ->body($failing ? "{$failing} failing." : 'All up.')
                            ->color($failing ? 'danger' : 'success')
                            ->icon($failing ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle')
                            ->send();
                    }),
                Tables\Actions\DeleteBulkAction::make(),
            ])
            ->emptyStateHeading('No sites yet')
            ->emptyStateDescription('Run `php artisan db:seed` to import the client list, or add a site.');
    }

    public static function checkNowAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('checkNow')
            ->label('Check now')
            ->icon('heroicon-m-arrow-path')
            ->color('gray')
            ->visible(fn (Site $record) => $record->is_active && filled($record->url))
            ->action(fn (Site $record) => self::runCheck($record));
    }

    /** Runs an uptime check and reads the SSL certificate of one site, then notifies the user. */
    public static function runCheck(Site $site): void
    {
        @set_time_limit(120);

        $result = app(SiteChecker::class)->check([$site])->get($site->id);
        app(SslChecker::class)->checkOne($site);

        if (! $result) {
            Notification::make()->title('This site is not monitored')->warning()->send();

            return;
        }

        $site->refresh();

        Notification::make()
            ->title($result->isUp ? "{$site->name} is up" : "{$site->name} is not responding")
            ->body($result->isUp
                ? "HTTP {$result->statusCode} in ".Number::format((int) $result->responseTimeMs).' ms.'
                : $result->error.($site->status === SiteStatus::Down ? '' : ' (Marked down after '.config('monitor.failures_before_down').' failed rounds in a row.)'))
            ->color($result->isUp ? 'success' : 'danger')
            ->icon($result->isUp ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle')
            ->send();
    }

    public static function sslColor(Site $site): ?string
    {
        $days = $site->sslDaysLeft();

        return match (true) {
            $days === null => null,
            $days < 0 => 'danger',
            $days <= config('monitor.ssl_warning_days') => 'warning',
            default => null,
        };
    }

    public static function sslDaysText(Site $site): string
    {
        $days = $site->sslDaysLeft();

        return $days < 0 ? 'Expired' : ($days === 0 ? 'Expires today' : "{$days} days left");
    }

    public static function getRelations(): array
    {
        return [
            ChecksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSites::route('/'),
            'create' => Pages\CreateSite::route('/create'),
            'view' => Pages\ViewSite::route('/{record}'),
            'edit' => Pages\EditSite::route('/{record}/edit'),
        ];
    }
}

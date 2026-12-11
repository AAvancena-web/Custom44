<?php

namespace App\Filament\Resources\SiteResource\Pages;

use App\Filament\Resources\SiteResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewSite extends ViewRecord
{
    protected static string $resource = SiteResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('checkNow')
                ->label('Check now')
                ->icon('heroicon-m-arrow-path')
                ->visible(fn () => $this->getRecord()->is_active && filled($this->getRecord()->url))
                ->action(fn () => SiteResource::runCheck($this->getRecord())),
            Actions\EditAction::make(),
        ];
    }
}

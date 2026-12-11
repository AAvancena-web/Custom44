<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum SiteStatus: string implements HasColor, HasIcon, HasLabel
{
    case Up = 'up';
    case Down = 'down';
    case Pending = 'pending';
    case NoWebsite = 'no_website';
    case Paused = 'paused';

    public function getLabel(): string
    {
        return match ($this) {
            self::Up => 'Up',
            self::Down => 'Down',
            self::Pending => 'Not checked yet',
            self::NoWebsite => 'No website yet',
            self::Paused => 'Paused',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Up => 'success',
            self::Down => 'danger',
            self::Pending => 'warning',
            self::NoWebsite, self::Paused => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Up => 'heroicon-m-check-circle',
            self::Down => 'heroicon-m-x-circle',
            self::Pending => 'heroicon-m-clock',
            self::NoWebsite => 'heroicon-m-minus-circle',
            self::Paused => 'heroicon-m-pause-circle',
        };
    }

    /** Lower sorts first: problems at the top. */
    public function sortOrder(): int
    {
        return match ($this) {
            self::Down => 0,
            self::Pending => 1,
            self::Up => 2,
            self::Paused => 3,
            self::NoWebsite => 4,
        };
    }
}

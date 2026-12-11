<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SeoStatus: string implements HasColor, HasLabel
{
    case NotReviewed = 'not_reviewed';
    case NeedsWork = 'needs_work';
    case InProgress = 'in_progress';
    case Optimised = 'optimised';

    public function getLabel(): string
    {
        return match ($this) {
            self::NotReviewed => 'Not reviewed',
            self::NeedsWork => 'Needs work',
            self::InProgress => 'In progress',
            self::Optimised => 'Optimised',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NotReviewed => 'gray',
            self::NeedsWork => 'danger',
            self::InProgress => 'warning',
            self::Optimised => 'success',
        };
    }
}

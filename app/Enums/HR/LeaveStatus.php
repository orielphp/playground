<?php

declare(strict_types=1);

namespace App\Enums\HR;

use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;

enum LeaveStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Taken = 'taken';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Taken => 'Taken',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Taken => 'info',
            self::Cancelled => 'gray',
        };
    }

    /** A lucide name, the playground's icon set. */
    public function getIcon(): string
    {
        return match ($this) {
            self::Pending => 'clock',
            self::Approved => 'check',
            self::Rejected => 'x',
            self::Taken => 'badge-check',
            self::Cancelled => 'circle-x',
        };
    }
}

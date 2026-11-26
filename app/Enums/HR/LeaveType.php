<?php

declare(strict_types=1);

namespace App\Enums\HR;

use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;

enum LeaveType: string implements HasColor, HasIcon, HasLabel
{
    case Annual = 'annual';
    case Sick = 'sick';
    case Personal = 'personal';
    case Unpaid = 'unpaid';
    case Parental = 'parental';

    public function getLabel(): string
    {
        return match ($this) {
            self::Annual => 'Annual Leave',
            self::Sick => 'Sick Leave',
            self::Personal => 'Personal Leave',
            self::Unpaid => 'Unpaid Leave',
            self::Parental => 'Parental Leave',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Annual => 'success',
            self::Sick => 'danger',
            self::Personal => 'info',
            self::Unpaid => 'warning',
            self::Parental => 'primary',
        };
    }

    /** A lucide name, the playground's icon set. */
    public function getIcon(): string
    {
        return match ($this) {
            self::Annual => 'sun',
            self::Sick => 'heart',
            self::Personal => 'user',
            self::Unpaid => 'banknote',
            self::Parental => 'gift',
        };
    }
}

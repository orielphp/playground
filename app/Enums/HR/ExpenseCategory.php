<?php

declare(strict_types=1);

namespace App\Enums\HR;

use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;

enum ExpenseCategory: string implements HasColor, HasIcon, HasLabel
{
    case Travel = 'travel';
    case Meals = 'meals';
    case Supplies = 'supplies';
    case Equipment = 'equipment';
    case Software = 'software';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Travel => 'Travel',
            self::Meals => 'Meals',
            self::Supplies => 'Supplies',
            self::Equipment => 'Equipment',
            self::Software => 'Software',
            self::Other => 'Other',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Travel => 'info',
            self::Meals => 'success',
            self::Supplies => 'warning',
            self::Equipment => 'primary',
            self::Software => 'gray',
            self::Other => 'gray',
        };
    }

    /** A lucide name, the playground's icon set. */
    public function getIcon(): string
    {
        return match ($this) {
            self::Travel => 'globe',
            self::Meals => 'cake',
            self::Supplies => 'shopping-cart',
            self::Equipment => 'wrench',
            self::Software => 'monitor',
            self::Other => 'ellipsis',
        };
    }
}

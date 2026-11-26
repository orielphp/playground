<?php

declare(strict_types=1);

namespace App\Enums;

use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasColor, HasIcon, HasLabel
{
    case New = 'new';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Processing => 'Processing',
            self::Shipped => 'Shipped',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Processing => 'warning',
            self::Shipped, self::Delivered => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** A lucide name, the playground's icon set. */
    public function getIcon(): string
    {
        return match ($this) {
            self::New => 'sparkles',
            self::Processing => 'refresh-cw',
            self::Shipped => 'truck',
            self::Delivered => 'badge-check',
            self::Cancelled => 'circle-x',
        };
    }
}

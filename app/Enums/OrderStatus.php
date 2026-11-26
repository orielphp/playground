<?php

declare(strict_types=1);

namespace App\Enums;

/** Method names are Filament v5's enum contracts; a later stage adds the Oriel interfaces. */
enum OrderStatus: string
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

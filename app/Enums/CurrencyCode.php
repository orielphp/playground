<?php

declare(strict_types=1);

namespace App\Enums;

use Oriel\Oriel\Support\Contracts\HasLabel;

/** ISO 4217, uppercase as stored. */
enum CurrencyCode: string implements HasLabel
{
    case Usd = 'USD';
    case Eur = 'EUR';
    case Gbp = 'GBP';
    case Cad = 'CAD';
    case Aud = 'AUD';
    case Jpy = 'JPY';
    case Brl = 'BRL';
    case Inr = 'INR';

    public function getLabel(): string
    {
        return match ($this) {
            self::Usd => 'US dollar',
            self::Eur => 'Euro',
            self::Gbp => 'Pound sterling',
            self::Cad => 'Canadian dollar',
            self::Aud => 'Australian dollar',
            self::Jpy => 'Japanese yen',
            self::Brl => 'Brazilian real',
            self::Inr => 'Indian rupee',
        };
    }
}

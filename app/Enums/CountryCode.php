<?php

declare(strict_types=1);

namespace App\Enums;

use Oriel\Oriel\Support\Contracts\HasLabel;

/** ISO 3166-1 alpha-2, uppercase as Oriel's Country field submits it. */
enum CountryCode: string implements HasLabel
{
    case Us = 'US';
    case Gb = 'GB';
    case De = 'DE';
    case Fr = 'FR';
    case Ca = 'CA';
    case Au = 'AU';
    case Nl = 'NL';
    case Br = 'BR';
    case Jp = 'JP';
    case In = 'IN';

    public function getLabel(): string
    {
        return match ($this) {
            self::Us => 'United States',
            self::Gb => 'United Kingdom',
            self::De => 'Germany',
            self::Fr => 'France',
            self::Ca => 'Canada',
            self::Au => 'Australia',
            self::Nl => 'Netherlands',
            self::Br => 'Brazil',
            self::Jp => 'Japan',
            self::In => 'India',
        };
    }
}

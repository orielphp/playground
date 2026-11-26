<?php

declare(strict_types=1);

namespace App\Enums\HR;

use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;

enum EmploymentType: string implements HasColor, HasIcon, HasLabel
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Contractor = 'contractor';
    case Intern = 'intern';

    public function getLabel(): string
    {
        return match ($this) {
            self::FullTime => 'Full Time',
            self::PartTime => 'Part Time',
            self::Contractor => 'Contractor',
            self::Intern => 'Intern',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::FullTime => 'success',
            self::PartTime => 'info',
            self::Contractor => 'warning',
            self::Intern => 'gray',
        };
    }

    /** A lucide name, the playground's icon set. */
    public function getIcon(): string
    {
        return match ($this) {
            self::FullTime => 'users',
            self::PartTime => 'clock',
            self::Contractor => 'briefcase',
            self::Intern => 'graduation-cap',
        };
    }
}

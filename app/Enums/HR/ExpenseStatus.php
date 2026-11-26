<?php

declare(strict_types=1);

namespace App\Enums\HR;

use Oriel\Oriel\Support\Contracts\HasColor;
use Oriel\Oriel\Support\Contracts\HasIcon;
use Oriel\Oriel\Support\Contracts\HasLabel;

enum ExpenseStatus: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Reimbursed = 'reimbursed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Reimbursed => 'Reimbursed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted => 'info',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Reimbursed => 'primary',
        };
    }

    /** A lucide name, the playground's icon set. */
    public function getIcon(): string
    {
        return match ($this) {
            self::Draft => 'pencil',
            self::Submitted => 'send',
            self::Approved => 'check',
            self::Rejected => 'x',
            self::Reimbursed => 'banknote',
        };
    }
}

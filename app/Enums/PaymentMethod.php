<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case CreditCard = 'credit_card';
    case BankTransfer = 'bank_transfer';
    case Paypal = 'paypal';
    case ApplePay = 'apple_pay';
    case GooglePay = 'google_pay';

    public function getLabel(): string
    {
        return match ($this) {
            self::CreditCard => 'Credit card',
            self::BankTransfer => 'Bank transfer',
            self::Paypal => 'PayPal',
            self::ApplePay => 'Apple Pay',
            self::GooglePay => 'Google Pay',
        };
    }
}

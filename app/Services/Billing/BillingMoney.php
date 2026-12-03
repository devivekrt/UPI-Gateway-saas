<?php

namespace App\Services\Billing;

use Illuminate\Validation\ValidationException;

class BillingMoney
{
    public static function paise(string $value): int
    {
        if (! preg_match('/^(0|[1-9][0-9]{0,12})(?:\.([0-9]{1,2}))?$/', $value, $m)) {
            throw ValidationException::withMessages(['amount' => 'Enter a valid INR amount with up to two decimals.']);
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public static function display(int $paise): string
    {
        return intdiv($paise, 100).'.'.str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }
}

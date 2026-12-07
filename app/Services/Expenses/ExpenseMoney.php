<?php

namespace App\Services\Expenses;

use Illuminate\Validation\ValidationException;

final class ExpenseMoney
{
    public static function minor(mixed $value, string $currency, string $field = 'amount'): int
    {
        $digits = config("expenses.currencies.{$currency}.digits");
        $value = (string) $value;
        if ($digits === null || ! preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages([$field => 'Enter a valid amount with up to 9 whole digits.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        if ($digits === 0 && (int) $fraction !== 0) {
            throw ValidationException::withMessages([$field => "{$currency} amounts must be whole numbers."]);
        }

        return (int) $whole * (10 ** $digits) + ($digits ? (int) str_pad($fraction, $digits, '0') : 0);
    }

    public static function decimal(int $minor, string $currency): string
    {
        $digits = (int) config("expenses.currencies.{$currency}.digits", 2);
        $factor = 10 ** $digits;

        return ($minor < 0 ? '-' : '').intdiv(abs($minor), $factor).($digits ? '.'.str_pad((string) (abs($minor) % $factor), $digits, '0', STR_PAD_LEFT) : '');
    }

    public static function display(int $minor, string $currency): string
    {
        return $currency.' '.number_format((float) self::decimal($minor, $currency), (int) config("expenses.currencies.{$currency}.digits", 2));
    }
}

<?php

namespace App\Support;

class Money
{
    public static function format(float $amount, bool $showPositiveSign = false): string
    {
        $locale = str_replace('_', '-', config('app.locale', 'en'));
        $currency = strtoupper(config('app.currency', 'USD'));
        $symbol = match ($currency) {
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            default => $currency,
        };

        $formatted = str_starts_with($locale, 'fr')
            ? number_format(abs($amount), 2, ',', ' ').' '.$symbol
            : (in_array($currency, ['USD', 'EUR', 'GBP'], true) ? $symbol : $symbol.' ').number_format(abs($amount), 2, '.', ',');

        $sign = $amount < 0 ? '−' : ($showPositiveSign && $amount > 0 ? '+' : '');

        return $sign.$formatted;
    }
}

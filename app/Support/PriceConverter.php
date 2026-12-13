<?php

namespace App\Support;

use App\Models\Setting;

class PriceConverter
{
    public const RATE_KEY = 'usd_uah_rate';

    public static function rate(): float
    {
        $rate = (float) Setting::getValue(self::RATE_KEY, env('USD_UAH_RATE', 41.5));

        return $rate > 0 ? $rate : 41.5;
    }

    public static function toUah(mixed $usd): float
    {
        $amount = self::toFloat($usd);
        if ($amount <= 0) {
            return 0.0;
        }

        return round($amount * self::rate(), 0);
    }

    public static function toUsd(mixed $uah): float
    {
        $amount = self::toFloat($uah);
        if ($amount <= 0) {
            return 0.0;
        }

        return round($amount / self::rate(), 2);
    }

    public static function formatUah(mixed $usd): string
    {
        return number_format(self::toUah($usd), 0, '.', ' ');
    }

    private static function toFloat(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_string($value)) {
            $value = str_replace([' ', ','], ['', '.'], $value);
        }

        return (float) $value;
    }
}

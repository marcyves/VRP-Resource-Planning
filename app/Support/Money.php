<?php

namespace App\Support;

/**
 * Single display formatter for amounts shown to users.
 *
 * French format everywhere in the UI: thousands separated by a space,
 * comma as decimal separator, euro sign after the amount
 * (e.g. "1 560,00 €"). Machine-readable values (CSV exports, data
 * attributes, electronic invoicing, form prefills) must NOT use this.
 */
class Money
{
    public static function format(float|int|string|null $amount, int $decimals = 2): string
    {
        return self::amount($amount, $decimals).' €';
    }

    /**
     * Formatted number without the euro sign, for contexts where the
     * surrounding label already carries it (translations, "€ TTC", "€/h").
     */
    public static function amount(float|int|string|null $amount, int $decimals = 2): string
    {
        return number_format((float) $amount, $decimals, ',', ' ');
    }
}

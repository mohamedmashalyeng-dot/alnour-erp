<?php

use App\Modules\Core\Support\Money;

if (! function_exists('money')) {
    /** Format integer minor units for display. */
    function money(?int $minor, bool $withSymbol = true): string
    {
        return Money::format((int) $minor, $withSymbol);
    }
}

if (! function_exists('money_input')) {
    /** Integer minor units -> decimal string for form inputs. */
    function money_input(?int $minor): string
    {
        return Money::toDecimal((int) $minor);
    }
}

if (! function_exists('price')) {
    /** Customer-facing price: like money(), but whole amounts drop the zero fraction ("750 ج.م"). */
    function price(?int $minor): string
    {
        $decimals = (int) config('erp.currency.decimals', 2);
        $whole = $decimals === 0 || ((int) $minor) % (10 ** $decimals) === 0;
        if (! $whole) {
            return money($minor);
        }
        $parts = explode('.', Money::format((int) $minor, false));

        return $parts[0].' '.config('erp.currency.symbol');
    }
}

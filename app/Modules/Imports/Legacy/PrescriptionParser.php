<?php

namespace App\Modules\Imports\Legacy;

/**
 * Reads the prescription notation used in the shop's sheets into hundredths of a dioptre:
 *   "R(-5.0/-1.0/45) & L(-2.25/-2.25/100)&(add+2.50)"  → od/os sph, cyl, axis + add
 *   "R(+0.50) & L(+1.25/-0.75/5)", "PLANO"
 */
class PrescriptionParser
{
    private const EYE = '/([RL])\s*\(\s*([+-]?\d+(?:\.\d+)?)\s*(?:\/\s*([+-]?\d+(?:\.\d+)?)\s*(?:\/\s*(\d{1,3}))?)?\s*\)/i';

    private const ADD = '/ADD\s*\(?\s*\+?\s*(\d+(?:\.\d+)?)/i';

    /** @return array{od_sph:?int, od_cyl:?int, od_axis:?int, os_sph:?int, os_cyl:?int, os_axis:?int, add:?int}|null */
    public static function parse(string $text): ?array
    {
        $out = ['od_sph' => null, 'od_cyl' => null, 'od_axis' => null, 'os_sph' => null, 'os_cyl' => null, 'os_axis' => null, 'add' => null];
        if (preg_match('/^\s*plano\s*$/i', $text)) {
            $out['od_sph'] = $out['os_sph'] = 0;

            return $out;
        }
        if (! preg_match_all(self::EYE, $text, $matches, PREG_SET_ORDER)) {
            return null;
        }
        foreach ($matches as $m) {
            $eye = strtoupper($m[1]) === 'R' ? 'od' : 'os';
            if ($out["{$eye}_sph"] !== null) {
                continue; // first value wins if an eye is written twice
            }
            $out["{$eye}_sph"] = self::hundredths($m[2]);
            $cyl = isset($m[3]) && $m[3] !== '' ? self::hundredths($m[3]) : null;
            $out["{$eye}_cyl"] = $cyl ?: null;
            $out["{$eye}_axis"] = $cyl && isset($m[4]) && $m[4] !== '' ? (int) $m[4] : null;
        }
        if (preg_match(self::ADD, $text, $a)) {
            $out['add'] = self::hundredths($a[1]);
        }

        return $out;
    }

    private static function hundredths(string $v): int
    {
        return (int) round(((float) $v) * 100);
    }
}

<?php

namespace App\Modules\Imports\Legacy;

use App\Modules\Core\Support\Money;

/**
 * Turns one row of the shop's inventory sheet into ProductService input.
 *
 * Columns: الكود (model code), المورد, BRAND (mixes real brands and supplier names), # (a formula
 * "price × remaining stock" — the multiplier is the selling price), وصف الكود (full / half / frameless),
 * الشكل (shape), CLAS (men / women / unisex / kids), الخامه (material), النوع (quality grade), الحجم, وصف اللون.
 * Purchase prices are not in the sheets, so they import as 0 and can be filled in later.
 */
class ProductMapper
{
    /** Supplier names written several ways in the sheets. */
    public const SUPPLIER_ALIASES = ['luxflex' => 'لوكس فليكس', 'لوكس فليكس' => 'لوكس فليكس', 'ال هاشم' => 'آل هاشم', 'marco barrera' => 'ماركو بيرار'];

    /** Values that are not suppliers (internal transfers, marks, numbers). */
    public const NOT_SUPPLIERS = ['فرع كفرالزيات', '*', 'plano'];

    /** @return array{name:string, type:string, brand:?string, supplier:?string, frame_type:?string, frame_material:?string, gender:?string, purchase:int, selling:int, description:?string} */
    public static function map(array $r, string $code): array
    {
        $all = mb_strtolower(implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', [$code, $r['الشكل'] ?? '', $r['وصف اللون'] ?? '', $r['BRAND'] ?? '', $r['وصف الكود'] ?? ''])));
        $type = str_contains($all, 'شمس') || preg_match('/\bsun/u', $all) ? 'sunglasses' : 'frame';
        $shape = self::clean($r['الشكل'] ?? null);
        if (in_array($shape, ['شمس'], true)) {
            $shape = null;
        }

        [$brand, $supplierFromBrand] = self::brandOrSupplier($r['BRAND'] ?? null);
        $supplier = self::supplier($r['المورد'] ?? null) ?? $supplierFromBrand;

        $isArabicCode = (bool) preg_match('/\p{Arabic}/u', $code);
        $prefix = $type === 'sunglasses' ? 'نظارة شمس' : 'إطار'.($shape ? ' '.$shape : '');
        $name = $isArabicCode ? ($type === 'sunglasses' && ! str_contains($code, 'نظار') ? 'نظارة '.$code : $code) : $prefix.' '.$code;

        $desc = array_filter([
            ($v = self::clean($r['النوع'] ?? null)) ? 'الفئة: '.$v : null,
            ($v = self::clean($r['الخامه'] ?? null)) ? 'الخامة: '.$v : null,
            ($v = self::clean($r['وصف الكود'] ?? null)) ? 'الإطار: '.$v : null,
            ($v = self::clean($r['التاريخ'] ?? null)) ? 'تاريخ الإضافة في الشيت: '.$v : null,
        ]);

        return [
            'name' => mb_substr($name, 0, 255),
            'type' => $type,
            'brand' => $brand,
            'supplier' => $supplier,
            'frame_type' => self::frameType($r['وصف الكود'] ?? null),
            'frame_material' => self::material($r['الخامه'] ?? null),
            'gender' => self::gender($r['CLAS'] ?? null),
            'purchase' => 0,
            'selling' => self::price($r['#'] ?? null) ?? self::price($r['##'] ?? null) ?? 0,
            'description' => $desc ? implode("\n", $desc) : null,
        ];
    }

    /** "=Table15[[#This Row],[الرصيد]]*500", "=1100*Table152[...]" or 650 → minor units. */
    public static function price(mixed $v): ?int
    {
        if (is_int($v) || is_float($v)) {
            return $v > 0 ? Money::parse(number_format((float) $v, 2, '.', '')) : null;
        }
        $s = (string) $v;
        if ($s === '') {
            return null;
        }
        $s = preg_replace('/Table\w*\[\[.*?\]\]/u', '', $s);
        if (preg_match('/(\d+(?:\.\d+)?)/', $s, $m) && (float) $m[1] > 0) {
            return Money::parse(number_format((float) $m[1], 2, '.', ''));
        }

        return null;
    }

    public static function supplier(mixed $v): ?string
    {
        $s = self::clean($v);
        if ($s === null || is_numeric($s) || str_starts_with($s, '=') || in_array(mb_strtolower($s), self::NOT_SUPPLIERS, true)) {
            return null;
        }

        return self::SUPPLIER_ALIASES[mb_strtolower($s)] ?? $s;
    }

    /** @return array{0:?string, 1:?string} [brand, supplier] — Arabic names in BRAND are suppliers */
    private static function brandOrSupplier(mixed $v): array
    {
        $s = self::clean($v);
        if ($s === null || is_numeric($s) || str_starts_with($s, '=') || mb_strtolower($s) === 'plano' || str_contains($s, 'شمس')) {
            return [null, null];
        }
        if (isset(self::SUPPLIER_ALIASES[mb_strtolower($s)])) {
            return [null, self::SUPPLIER_ALIASES[mb_strtolower($s)]];
        }
        if (preg_match('/\p{Arabic}/u', $s)) {
            return [null, self::supplier($s)];
        }

        return [mb_substr($s, 0, 100), null];
    }

    private static function frameType(mixed $v): ?string
    {
        $s = mb_strtolower((string) $v);

        return match (true) {
            str_contains($s, 'half') => 'semi_rimless',
            (bool) preg_match('/fram(e)?l[ae]s|framless/', $s) => 'rimless',
            str_contains($s, 'full') => 'full_rim',
            default => null,
        };
    }

    private static function material(mixed $v): ?string
    {
        $s = mb_strtolower(trim((string) $v));

        return match (true) {
            $s === 'معدن' => 'metal',
            $s === 'ss' => 'stainless_steel',
            str_starts_with($s, 'tr') => 'tr90',
            $s === 'باغ' => 'acetate',
            default => null,
        };
    }

    private static function gender(mixed $v): ?string
    {
        $s = mb_strtolower(trim((string) $v));

        return match (true) {
            str_starts_with($s, 'uni') => 'unisex',
            str_starts_with($s, 'ki') => 'kids',
            str_starts_with($s, 'wom') => 'women',
            str_starts_with($s, 'man') => 'men',
            default => null,
        };
    }

    private static function clean(mixed $v): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $s === '' || $s === '*' ? null : $s;
    }
}

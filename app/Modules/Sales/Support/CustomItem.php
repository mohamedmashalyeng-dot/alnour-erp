<?php

namespace App\Modules\Sales\Support;

use App\Modules\Catalog\Enums\ProductType;
use App\Modules\Catalog\Models\Product;

/**
 * "Free" invoice line: the cashier types any description and price (extra lenses, maintenance, ...).
 *
 * Invoice lines always point at a product, so every free line points at one hidden, non-stock service
 * product. The typed description is stored on the line itself (sale_items.product_name) and the typed price
 * is the line's unit price. It never moves stock and has no cost. Only SaleService accepts a custom
 * name/price, and only for this product.
 */
final class CustomItem
{
    public const SKU = 'CUSTOM-ITEM';

    public static function product(): Product
    {
        return Product::query()->where('sku', self::SKU)->first() ?? Product::create([
            'name' => 'بند حر',
            'name_en' => 'Custom item',
            'sku' => self::SKU,
            'barcode' => self::SKU,
            'product_type' => ProductType::Service,
            'purchase_price' => 0,
            'selling_price' => 0,
            'track_stock' => false,
            'is_active' => true,
        ]);
    }

    public static function isCustom(Product $product): bool
    {
        return $product->sku === self::SKU;
    }
}

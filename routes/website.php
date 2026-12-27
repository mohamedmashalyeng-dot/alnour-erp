<?php

/*
| Public website (product showcase). No login. Served at the root of WEBSITE_DOMAIN when it is set,
| otherwise under /{WEBSITE_PREFIX} (default: the root "/"). The ERP itself is under /dashboard.
*/

use App\Modules\Website\Http\StorefrontController;
use Illuminate\Support\Facades\Route;

$domain = config('erp.website.domain');
$group = $domain ? Route::domain($domain) : Route::prefix((string) config('erp.website.prefix', ''));

$group->name('shop.')->group(function () {
    Route::get('/', [StorefrontController::class, 'home'])->name('home');
    Route::get('/products', [StorefrontController::class, 'products'])->middleware('throttle:storefront')->name('products');
    Route::get('/products/{product}/{slug?}', [StorefrontController::class, 'product'])->whereNumber('product')->middleware('throttle:storefront')->name('product');
    Route::post('/inquiries', [StorefrontController::class, 'inquiry'])->middleware('throttle:5,1')->name('inquiry');
    Route::get('/sitemap.xml', [StorefrontController::class, 'sitemap'])->middleware('throttle:sitemap')->name('sitemap');
});

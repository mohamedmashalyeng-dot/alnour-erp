<?php

return [
    'currency' => [
        'code' => env('ERP_CURRENCY', 'EGP'),
        // Number of minor-unit decimals (2 for SAR/AED/EGP/USD, 3 for KWD/JOD/BHD/OMR).
        'decimals' => (int) env('ERP_CURRENCY_DECIMALS', 2),
        'symbol' => env('ERP_CURRENCY_SYMBOL', 'ج.م'),
    ],

    'locales' => ['ar', 'en'],

    // Areas switched off for the current rollout phase (App\Modules\Core\Support\Features):
    // offline_pos, repairs, warranties, loyalty, ai_insights, finance, expenses, hr.
    // They vanish from the menu and dashboard and their pages answer 404; code and data stay.
    // Turn one back on by removing it from ERP_DISABLED_FEATURES in .env (empty = everything on).
    'disabled_features' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'ERP_DISABLED_FEATURES', 'offline_pos,repairs,warranties,loyalty,ai_insights,finance,hr'
    ))))),

    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // Security hardening (see docs/SECURITY-HARDENING.md).
    'security' => [
        // Where the bot-defence strike/ban counters live. The file store keeps them out of the database.
        'cache_store' => env('ERP_SECURITY_CACHE_STORE', env('CACHE_STORE', 'database') === 'array' ? 'array' : 'file'),
        // Two-factor authentication: users may enable it; with this on, admins MUST (they are sent to the setup page).
        // Run the scheduler from web traffic (after the response is sent) when the host cron is missing or broken.
        // Harmless next to a real cron: every task is overlap-protected. Turn it off once the cron entry works.
        'pseudo_cron' => (bool) env('ERP_PSEUDO_CRON', false),
        'require_2fa_for_admins' => (bool) env('ERP_REQUIRE_2FA', false),
        // Secret path segment of the external uptime monitor URL /health/backup/{token}. Empty = endpoint disabled.
        'health_token' => env('ERP_HEALTH_TOKEN', ''),
    ],

    // Backups. Off-site copies are ALWAYS encrypted with BACKUP_PASSPHRASE before they leave the server.
    'backup' => [
        'keep' => (int) env('BACKUP_KEEP', 30),
        'passphrase' => env('BACKUP_PASSPHRASE', ''),
        // Comma-separated: telegram, mail
        'offsite' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_OFFSITE', ''))))),
        'telegram_token' => env('BACKUP_TELEGRAM_TOKEN', ''),
        'telegram_chat' => env('BACKUP_TELEGRAM_CHAT', ''),
        'mail_to' => env('BACKUP_MAIL_TO', ''),
        // A backup older than this many hours turns the health check red.
        'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 30),
    ],

    // Spreadsheet imports (Phase 5)
    'imports' => [
        'max_file_kb' => 10240,
        'max_rows' => 20000,
        'chunk' => 200, // rows per processing step (browser polling or cron)
        // Hosts that remote spreadsheet links / image URLs may point to (exact or "*.domain").
        'allowed_hosts' => array_filter(array_merge(
            ['docs.google.com', '*.googleusercontent.com', 'sheets.googleapis.com'],
            explode(',', (string) env('ERP_IMPORT_ALLOWED_HOSTS', '')),
        )),
        // Absolute path to a Google service-account JSON key (outside public/). Optional.
        'google_service_account' => env('GOOGLE_SERVICE_ACCOUNT_JSON', ''),
    ],

    // Optional AI analytics (Phase 4). Only aggregated, branch-authorized figures are sent.
    'ai' => [
        'enabled' => (bool) env('ERP_AI_ENABLED', false),
        'api_key' => env('ANTHROPIC_API_KEY', ''),
        'model' => env('ERP_AI_MODEL', 'claude-opus-5-5'),
    ],

    // Internal barcode prefix (EAN-13 in-store range 20-29) used when a product has no barcode.
    'barcode_prefix' => env('ERP_BARCODE_PREFIX', '29'),

    'uploads' => [
        'image_max_kb' => 2048,
        'image_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
    ],

    // Default values for DB-backed settings (App\Modules\Core\Services\Settings).
    'defaults' => [
        'tax_enabled' => false,
        'prices_include_tax' => true,
        'costing_method' => 'weighted_average', // weighted_average | last_purchase
        'walk_in_customer_enabled' => true,
        'max_discount_percent' => 10, // for users with sales.discount but without sales.discount-unlimited
        'company_name' => env('APP_NAME', 'Eyewear ERP'),
        'company_tax_number' => '',
        'invoice_footer' => '',
        // Phase 3
        'cash_shift_required' => true,   // POS cash receipts require an open cashier shift
        'payment_terms_days' => 30,      // receivables older than this are "overdue"
        // Phase 4 reorder suggestions
        'reorder_lead_days' => 14,
        'reorder_safety_days' => 7,
        // Phase 6 offline POS: 'review' = accept oversold offline sales and flag them; 'reject' = keep them out and flag
        'offline_oversell_policy' => 'review',
        'offline_max_age_days' => 7,
        // Eyewear module
        'loyalty_enabled' => false,
        'loyalty_points_per_unit' => 1,       // points per 1 currency unit (after discounts)
        'loyalty_point_value' => 5,           // minor units one point is worth when redeemed
        'loyalty_min_redeem' => 100,
        'loyalty_max_redeem_percent' => 50,   // max share of an invoice payable with points
        'loyalty_silver_threshold' => 1000,   // lifetime points → silver (×1.25)
        'loyalty_gold_threshold' => 5000,     // lifetime points → gold (×1.5)
        'repair_service_product_id' => null,  // service product used to invoice repairs
        // Public website (edited from Website → Website settings)
        'website_enabled' => true,
        'website_show_prices' => true,
        'website_show_stock' => true,
        'website_hero_title' => 'اكتشف تجربة بصرية مميزة مع أفضل النظارات والعدسات الطبية والشمسية',
        'website_hero_subtitle' => 'خدمة ما بعد البيع المجانية وخصومات حصرية لعملائنا',
        'website_about' => 'النور للبصريات شركة رائدة في مجال النظارات والعناية بالعين في مصر. نقدم النظارات الطبية ونظارات الشمس والعدسات الطبية والعدسات اللاصقة والعيون الصناعية، مع استشارات طبية للعيون. مع النور للبصريات، سننير لك حياتك!',
        'website_tagline' => 'نُنير لك حياتك',
        'website_hours' => 'يومياً ما عدا الجمعة، من 10 صباحاً إلى 10 مساءً',
        'website_phone' => '',
        'website_whatsapp' => '',             // local or international number; shown as a WhatsApp button
        'website_whatsapp_country_code' => '20',
        'website_facebook' => '',
        'website_instagram' => '',
        'website_tiktok' => '',
        // Cinematic intro on the home page (campaign banner)
        'website_intro_enabled' => true,
        'website_intro_lens_left' => 'BLACK FRIDAY',
        'website_intro_lens_right' => '20%',
        'website_intro_caption' => 'عروض البلاك فرايداي — خصم 20%',
    ],

    // Public website routing. With WEBSITE_DOMAIN set (e.g. alnouroptical.com) the site is served at that
    // domain's root; otherwise it lives under /{prefix} (default: the site root "/"). The ERP is at /dashboard.
    'website' => [
        'domain' => env('WEBSITE_DOMAIN'),
        'prefix' => env('WEBSITE_PREFIX', ''),
        'per_page' => 24,
    ],
];

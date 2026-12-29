<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Str;

/**
 * Whole areas of the system that can be switched off for a rollout phase
 * (config erp.disabled_features / env ERP_DISABLED_FEATURES).
 *
 * A disabled feature disappears from the menu and the dashboard, and its pages answer 404.
 * Its code, data and background postings (e.g. accounting entries for sales) stay in place,
 * so turning it back on later loses nothing.
 */
class Features
{
    /** Feature => route-name patterns that belong to it. */
    public const ROUTES = [
        'offline_pos' => ['pos.offline', 'pos.offline.*', 'offline.*'],
        'repairs' => ['optical.repairs', 'optical.repairs.*'],
        'warranties' => ['optical.warranties', 'optical.warranties.*'],
        'loyalty' => ['optical.loyalty', 'optical.loyalty.*'],
        'ai_insights' => ['reports.insights'],
        'finance' => ['accounting.*', 'bank.*', 'payroll.*'],
        // Drawers, branch safes, collection and withdrawal: needed from the first phase, so not part of finance.
        'cash' => ['cash.*'],
        // Branch expenses (rent, electricity, in-store...) can be used without the rest of finance.
        'expenses' => ['expenses.*', 'attachments.show'],
        'hr' => ['hr.*'],
    ];

    /** @return list<string> */
    public static function disabled(): array
    {
        return array_values(array_intersect((array) config('erp.disabled_features', []), array_keys(self::ROUTES)));
    }

    public static function enabled(string $feature): bool
    {
        return ! in_array($feature, self::disabled(), true);
    }

    /** Whether the page with this route name belongs to an enabled feature (or to none). */
    public static function routeEnabled(?string $route): bool
    {
        if ($route === null) {
            return true;
        }
        foreach (self::disabled() as $feature) {
            if (Str::is(self::ROUTES[$feature], $route)) {
                return false;
            }
        }

        return true;
    }
}

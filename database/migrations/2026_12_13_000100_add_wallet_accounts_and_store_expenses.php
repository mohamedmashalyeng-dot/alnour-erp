<?php

use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Payment by InstaPay and Vodafone Cash (accounts 1126 / 1127 + their account mappings) and the
 * "in-store expenses" expense category (account 6850).
 *
 * On an installation whose chart of accounts is already seeded, re-run the (idempotent) chart seeder:
 * it only adds what is missing and never changes accounts the accountant edited. A fresh database
 * has no chart yet and gets everything from `php artisan db:seed`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('accounts')->where('code', '1100')->exists()) {
            (new ChartOfAccountsSeeder)->run();
        }
    }

    public function down(): void
    {
        // Accounts may already carry postings: they are kept.
    }
};

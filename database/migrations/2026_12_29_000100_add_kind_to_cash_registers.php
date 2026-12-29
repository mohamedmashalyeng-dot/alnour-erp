<?php

use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every branch has a cash drawer (where sales are paid) and a branch safe. The main safe is the total of the
 * three branch safes. `kind` tells them apart; every existing register is a drawer.
 *
 * Also adds the "owner's drawings" equity account (3300) used when money is withdrawn: on an installation whose
 * chart of accounts is already seeded, the idempotent chart seeder is re-run (it only adds what is missing).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->string('kind', 8)->default('drawer')->after('name')->comment('drawer|safe');
        });

        if (DB::table('accounts')->where('code', '1100')->exists()) {
            (new ChartOfAccountsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('cash_registers', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hand-over of the goods of an invoice (glasses ordered from the lab are delivered days after the sale).
 *
 * delivery_status: pending (being made) → ready (customer can collect) → delivered.
 * Invoices that existed before this migration were handed over at the counter: they are "delivered"
 * (at their sale time), so they never show up as pending. delivered_at / delivered_by are only filled
 * when goods are handed over later through the Deliveries page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('delivery_status', 16)->default('delivered')->after('return_status')->comment('pending | ready | delivered');
            $table->date('delivery_due_on')->nullable()->after('delivery_status')->comment('Date promised to the customer');
            $table->timestamp('ready_at')->nullable()->after('delivery_due_on');
            $table->timestamp('delivered_at')->nullable()->after('ready_at')->comment('Set only by a later hand-over');
            $table->foreignId('delivered_by')->nullable()->after('delivered_at')->constrained('users')->nullOnDelete();
            $table->index(['branch_id', 'delivery_status']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'delivery_status']);
            $table->dropConstrainedForeignId('delivered_by');
            $table->dropColumn(['delivery_status', 'delivery_due_on', 'ready_at', 'delivered_at']);
        });
    }
};

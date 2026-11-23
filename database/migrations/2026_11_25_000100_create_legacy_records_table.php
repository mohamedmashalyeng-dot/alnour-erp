<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Archive of the shop's history imported from its old Excel workbooks (invoices, deliveries, expenses,
 * supplier withdrawals, lens orders). Read-only history: it is shown in the dashboard but never posted to
 * stock or accounting, because most old invoices have no amounts. Rows are keyed by (source_sheet,
 * source_row) so re-running the import never duplicates them.
 *
 * Prescriptions imported from those invoices are real prescriptions; `source` tells them apart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_records', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24)->index();             // invoice | delivery | expense | supplier_withdrawal | lens_order
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->date('occurred_on')->nullable()->index();
            $table->string('reference', 32)->nullable()->index(); // old invoice / receipt number
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('party_name')->nullable();          // customer / supplier / payee as written
            $table->string('phone', 32)->nullable()->index();
            $table->bigInteger('amount')->nullable();          // minor units, only when the sheet had a number
            $table->bigInteger('paid')->nullable();
            $table->bigInteger('remaining')->nullable();
            $table->decimal('quantity', 10, 2)->nullable();
            $table->string('operation')->nullable();           // e.g. شنبر+عدسات, صيانه
            $table->string('frame_code', 64)->nullable()->index();
            $table->string('lenses')->nullable();
            $table->string('lens_quality', 64)->nullable();
            $table->string('doctor')->nullable();
            $table->string('prescription_text')->nullable();
            $table->string('payment_method', 64)->nullable();
            $table->text('details')->nullable();
            $table->string('source_sheet', 64);
            $table->unsignedInteger('source_row');
            $table->timestamp('created_at')->nullable();
            $table->unique(['source_sheet', 'source_row']);
            $table->index(['kind', 'branch_id', 'occurred_on']);
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->string('source', 16)->default('manual')->after('status')->comment('manual|legacy_import');
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropColumn('source');
        });
        Schema::dropIfExists('legacy_records');
    }
};

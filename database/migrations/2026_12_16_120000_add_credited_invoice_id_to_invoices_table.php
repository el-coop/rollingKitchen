<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        // Production already has the column from a failed run; the next migration fixes it there
        if (Schema::hasColumn('invoices', 'credited_invoice_id')) {
            return;
        }
        Schema::table('invoices', function (Blueprint $table) {
            $table->bigInteger('credited_invoice_id')->unsigned()->nullable()->after('owner_type');
            $table->foreign('credited_invoice_id')
                ->references('id')->on('invoices');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['credited_invoice_id']);
            $table->dropColumn('credited_invoice_id');
        });
    }
};

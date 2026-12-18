<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        // Only production's invoices.id is int; elsewhere the column and foreign key already match
        if (Schema::getColumnType('invoices', 'id') == 'bigint') {
            return;
        }
        Schema::table('invoices', function (Blueprint $table) {
            $table->integer('credited_invoice_id')->unsigned()->nullable()->after('owner_type')->change();
            $table->foreign('credited_invoice_id')
                ->references('id')->on('invoices');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        if (Schema::getColumnType('invoices', 'id') == 'bigint') {
            return;
        }
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['credited_invoice_id']);
            $table->bigInteger('credited_invoice_id')->unsigned()->nullable()->after('owner_type')->change();
        });
    }
};

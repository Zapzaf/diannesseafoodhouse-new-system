<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An approved supplier delivery can now be encoded to the Purchase
     * Module as an APV (default), a PCV, or a COD Purchase CV. The delivery
     * remembers which one was chosen, and PCVs/CVs get the same unique
     * delivery link APVs already have, so a delivery produces at most one.
     */
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->string('voucher_type', 3)->nullable()->after('status');
        });

        Schema::table('petty_cash_vouchers', function (Blueprint $table): void {
            $table->foreignId('delivery_id')->nullable()->unique()->after('branch_id')
                ->constrained('deliveries')->nullOnDelete();
        });

        Schema::table('check_vouchers', function (Blueprint $table): void {
            $table->foreignId('delivery_id')->nullable()->unique()->after('branch_id')
                ->constrained('deliveries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('check_vouchers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_id');
        });

        Schema::table('petty_cash_vouchers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_id');
        });

        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropColumn('voucher_type');
        });
    }
};

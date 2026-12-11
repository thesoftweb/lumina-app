<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * Recebimentos de faturas entram no caixa: em qual conta o dinheiro entrou e a taxa cobrada (Asaas ou maquininha).
 * As baixas que já existem viram entradas nas contas (finance:sync-invoice-payments).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->foreignId('financial_account_id')->nullable()->after('payment_method')->constrained()->nullOnDelete();
            $table->decimal('fee_amount', 12, 2)->default(0)->after('amount');
        });

        Artisan::call('finance:sync-invoice-payments');
    }

    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('financial_account_id');
            $table->dropColumn('fee_amount');
        });
    }
};

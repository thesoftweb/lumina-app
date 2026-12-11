<?php

use App\Support\Finance\FinanceDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contas a pagar e caixa: plano de contas em dois níveis, contas financeiras (Asaas, Cora, PagBank, Caixa),
 * favorecidos, contas a pagar, contas fixas (recorrências) e movimentações (entradas e saídas reais de dinheiro).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_plans', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('company_id')->constrained('account_plans')->nullOnDelete();
            $table->string('key')->nullable()->unique()->after('code');
            $table->boolean('is_active')->default(true)->after('type');
            $table->unsignedSmallInteger('sort')->default(0)->after('is_active');
        });

        // Tipo livre de antes vira receita ou despesa
        DB::table('account_plans')
            ->whereRaw("LOWER(COALESCE(type, '')) IN ('income', 'receita', 'receitas', 'entrada', 'credit', 'credito', 'crédito')")
            ->update(['type' => 'income']);
        DB::table('account_plans')->where(fn ($query) => $query->whereNull('type')->orWhere('type', '!=', 'income'))
            ->update(['type' => 'expense']);

        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('kind')->default('supplier')->after('name');
            $table->string('pix_key')->nullable()->after('phone');
        });

        Schema::create('financial_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind');
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->date('opening_date');
            $table->boolean('is_active')->default(true);
            $table->json('settings')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('bill_recurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('account_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->string('frequency')->default('monthly');
            $table->unsignedTinyInteger('due_day');
            $table->unsignedTinyInteger('due_month')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->date('generated_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('account_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('bill_recurrence_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('financial_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('document_number')->nullable();
            $table->date('competence')->nullable();
            $table->date('due_date')->index();
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('installment_number')->nullable();
            $table->unsignedSmallInteger('installment_count')->nullable();
            $table->uuid('installment_group')->nullable()->index();
            $table->text('payment_code')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('status')->default('open')->index();
            $table->date('paid_on')->nullable();
            $table->decimal('interest', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->nullable();
            $table->string('receipt_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bill_recurrence_id', 'due_date']);
        });

        Schema::create('financial_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_account_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('direction');
            $table->decimal('amount', 12, 2);
            $table->foreignId('account_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->nullableMorphs('source');
            $table->uuid('transfer_group')->nullable()->index();
            $table->string('kind')->default('manual');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['financial_account_id', 'date']);
        });

        FinanceDefaults::install();
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_movements');
        Schema::dropIfExists('bills');
        Schema::dropIfExists('bill_recurrences');
        Schema::dropIfExists('financial_accounts');

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['kind', 'pix_key']);
        });

        DB::table('account_plans')->whereNotNull('key')->delete();

        Schema::table('account_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropUnique(['key']);
            $table->dropColumn(['key', 'is_active', 'sort']);
        });
    }
};

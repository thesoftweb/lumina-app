<?php

namespace Tests\Feature;

use App\Enums\Finance\FinancialAccountKind;
use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\MovementKind;
use App\Enums\PaymentType;
use App\Filament\Resources\FinancialAccounts\Pages\ManageFinancialAccounts;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Models\AccountPlan;
use App\Models\Company;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\FinancialMovement;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use App\Services\Asaas\PaymentSynchronizer;
use App\Services\Finance\CashMovements;
use App\Services\PaymentService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceCashTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private FinancialAccount $cash;

    private FinancialAccount $asaas;

    private FinancialAccount $cora;

    private FinancialAccount $pagbank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-15 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        $company = Company::create(['name' => 'Escola', 'email' => 'escola@example.test']);
        $user = User::factory()->create(['company_id' => $company->id]);
        $user->assignRole('secretary');
        $this->actingAs($user);

        FinancialAccount::query()->update(['opening_balance' => 0, 'opening_date' => '2027-01-01']);
        $this->cash = FinancialAccount::firstOfKind(FinancialAccountKind::Cash);
        $this->asaas = FinancialAccount::firstOfKind(FinancialAccountKind::Gateway);
        $this->cora = FinancialAccount::firstOfKind(FinancialAccountKind::Bank);
        $this->pagbank = FinancialAccount::firstOfKind(FinancialAccountKind::CardMachine);
        $this->pagbank->update(['settings' => ['debit_fee' => 1.5, 'debit_days' => 1, 'credit_fee' => 3.5, 'credit_days' => 30]]);

        $this->customer = Customer::create(['name' => 'Maria Responsável', 'document' => '096.234.214-94']);
    }

    public function test_each_payment_method_lands_in_the_right_account(): void
    {
        $this->pay($this->invoice(), 500, PaymentType::CASH);
        $this->pay($this->invoice(), 300, PaymentType::PIX);
        $this->pay($this->invoice(['billing_type' => 'enrollment']), 200, PaymentType::BANK_TRANSFER);

        $this->assertSame(500.0, $this->cash->balance());
        $this->assertSame(500.0, $this->cora->balance());
        $this->assertSame(0.0, $this->asaas->balance());

        $tuition = FinancialMovement::query()->where('financial_account_id', $this->cash->id)->sole();
        $this->assertSame(MovementKind::InvoicePayment, $tuition->kind);
        $this->assertSame(AccountPlan::idForKey('tuition'), $tuition->account_plan_id);
        $this->assertSame('Mensalidade março/2027 — Maria Responsável', $tuition->description);
        $this->assertSame(1, FinancialMovement::query()->where('account_plan_id', AccountPlan::idForKey('enrollment'))->count());
    }

    public function test_asaas_payment_enters_the_asaas_account_net_of_the_fee(): void
    {
        $asaasPayment = ['id' => 'pay_9', 'status' => 'RECEIVED', 'billingType' => 'PIX', 'value' => 500, 'netValue' => 498.01];
        $this->assertSame(1.99, PaymentSynchronizer::feeFor($asaasPayment));
        $this->assertSame(0.0, PaymentSynchronizer::feeFor(['status' => 'RECEIVED_IN_CASH', 'value' => 500, 'netValue' => 500]));

        $this->pay($this->invoice(), 500, PaymentType::PIX, [
            'asaas_payment_id' => 'pay_9', 'fee_amount' => PaymentSynchronizer::feeFor($asaasPayment),
            'notes' => 'Pagamento sincronizado do Asaas (RECEIVED)',
        ]);

        $this->assertSame(498.01, $this->asaas->balance());
        $fee = FinancialMovement::query()->where('kind', MovementKind::Fee)->sole();
        $this->assertSame(AccountPlan::idForKey('bank_fees'), $fee->account_plan_id);
        $this->assertSame(0.0, $this->cora->balance());

        // Baixa feita pela secretaria numa fatura com cobrança: o dinheiro veio por fora do Asaas
        $this->pay($this->invoice(), 100, PaymentType::PIX, [
            'asaas_payment_id' => 'pay_10', 'notes' => 'Recebido no sistema e baixado no Asaas (recebimento em dinheiro)',
        ]);
        $this->assertSame(100.0, $this->cora->balance());
    }

    public function test_card_payment_reaches_pagbank_on_the_settlement_day_minus_the_fee(): void
    {
        $this->pay($this->invoice(), 200, PaymentType::CREDIT_CARD);

        $income = FinancialMovement::query()->where('kind', MovementKind::InvoicePayment)->sole();
        $this->assertSame('2027-04-14', $income->date->toDateString());
        $this->assertSame('7.00', FinancialMovement::query()->where('kind', MovementKind::Fee)->sole()->amount);
        $this->assertSame(0.0, $this->pagbank->balance());
        $this->assertSame(193.0, $this->pagbank->pendingIncoming());
        $this->assertSame(193.0, $this->pagbank->balance(today()->setDate(2027, 4, 14)));
    }

    public function test_changing_reversing_or_deleting_the_payment_keeps_the_cash_in_sync(): void
    {
        $invoice = $this->invoice();
        $payment = $this->pay($invoice, 500, PaymentType::CASH);

        $payment->update(['financial_account_id' => $this->cora->id]);
        $this->assertSame(0.0, $this->cash->balance());
        $this->assertSame(500.0, $this->cora->balance());

        app(PaymentService::class)->reversePayment($payment);
        $this->assertSame(0, FinancialMovement::count());

        $this->pay($invoice->refresh(), 500, PaymentType::CASH);
        $invoice->refresh()->delete();
        $this->assertSame(0, FinancialMovement::count());
    }

    public function test_office_chooses_the_account_when_receiving_from_the_invoice_screen(): void
    {
        $invoice = $this->invoice();

        Livewire::test(EditInvoice::class, ['record' => $invoice->getKey()])
            ->callAction('receivePayment', [
                'kind' => 'full', 'amount' => 500, 'payment_method' => 'pix',
                'financial_account_id' => $this->cash->id, 'payment_date' => '2027-03-15',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame($this->cash->id, $invoice->payments()->sole()->financial_account_id);
        $this->assertSame(500.0, $this->cash->balance());
    }

    public function test_transfer_moves_money_and_adjustment_matches_the_statement(): void
    {
        $this->pay($this->invoice(), 1000, PaymentType::PIX);
        $movements = app(CashMovements::class);

        $movements->transfer($this->cora->id, $this->cash->id, '2027-03-15', 300);
        $this->assertSame(700.0, $this->cora->balance());
        $this->assertSame(300.0, $this->cash->balance());

        $adjustment = $movements->adjust($this->cora, '2027-03-15', 690, 'Tarifa do banco');
        $this->assertSame(MovementDirection::Out, $adjustment->direction);
        $this->assertSame('10.00', $adjustment->amount);
        $this->assertSame(690.0, $this->cora->balance());
        $this->assertNull($movements->adjust($this->cora, '2027-03-15', 690, 'Nada a ajustar'));

        // Excluir uma ponta da transferência exclui as duas; lançamento automático não sai por aqui
        $movements->delete(FinancialMovement::query()->where('kind', MovementKind::Transfer)->first());
        $this->assertSame(0, FinancialMovement::query()->where('kind', MovementKind::Transfer)->count());
        $this->assertThrows(fn () => $movements->delete(FinancialMovement::query()->where('kind', MovementKind::InvoicePayment)->first()));
    }

    public function test_office_records_income_and_imports_older_payments_once(): void
    {
        $invoice = $this->invoice();
        InvoicePayment::withoutEvents(fn () => InvoicePayment::create([
            'invoice_id' => $invoice->id, 'payment_date' => '2027-02-10', 'amount' => 450, 'payment_method' => 'cash',
        ]));
        $this->assertSame(0, FinancialMovement::count());

        Livewire::test(ManageFinancialAccounts::class)
            ->callAction('importInvoicePayments')
            ->assertNotified('1 recebimento lançado')
            ->callAction('importInvoicePayments')
            ->assertNotified('Nada para importar')
            ->callAction('income', [
                'description' => 'Venda de uniformes', 'amount' => 120, 'date' => '2027-03-15',
                'financial_account_id' => $this->cash->id, 'account_plan_id' => AccountPlan::idForKey('uniform'),
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(570.0, $this->cash->balance());
    }

    private function invoice(array $attributes = []): Invoice
    {
        return Invoice::create([
            'customer_id' => $this->customer->id, 'issue_date' => '2027-03-01', 'due_date' => '2027-03-10',
            'amount' => 500, 'balance' => 500, 'status' => 'open', 'billing_type' => 'tuition',
            'billing_period_start' => '2027-03-01', 'billing_period_end' => '2027-03-31',
            ...$attributes,
        ]);
    }

    private function pay(Invoice $invoice, float $amount, PaymentType $method, array $attributes = []): InvoicePayment
    {
        return app(PaymentService::class)->settleInvoice(
            invoice: $invoice, amount: $amount, paymentMethod: $method->value, paymentDate: today(),
            notes: $attributes['notes'] ?? null, attributes: collect($attributes)->except('notes')->all(),
        );
    }
}

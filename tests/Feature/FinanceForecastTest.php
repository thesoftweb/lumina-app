<?php

namespace Tests\Feature;

use App\Enums\Finance\FinancialAccountKind;
use App\Enums\Finance\RecurrenceFrequency;
use App\Filament\Pages\CashFlowPage;
use App\Filament\Pages\MonthlyResultPage;
use App\Filament\Widgets\BillsOverviewWidget;
use App\Filament\Widgets\CashProjectionChart;
use App\Models\AcademicYear;
use App\Models\AccountPlan;
use App\Models\BillRecurrence;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Services\Finance\Bills;
use App\Services\Finance\CashFlow;
use App\Services\Finance\CashMovements;
use App\Services\Finance\DelinquencyRate;
use App\Services\Finance\MonthlyResult;
use App\Services\Finance\Recurrences;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceForecastTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Enrollment $enrollment;

    private FinancialAccount $cora;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-15 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        Company::create(['name' => 'Escola', 'email' => 'escola@example.test']);

        FinancialAccount::query()->update(['opening_balance' => 0, 'opening_date' => '2027-03-01']);
        $this->cora = FinancialAccount::firstOfKind(FinancialAccountKind::Bank);
        $this->cora->update(['opening_balance' => 5000]);

        $year = AcademicYear::create(['description' => '2027', 'year' => 2027, 'start_at' => '2027-02-01', 'end_at' => '2027-12-15', 'is_default' => true]);
        $classroom = Classroom::create(['name' => '1º A', 'level_id' => Level::create(['name' => 'Fundamental'])->id, 'academic_year_id' => $year->id]);
        $this->customer = Customer::create(['name' => 'Maria Responsável', 'document' => '096.234.214-94']);
        $student = Student::create(['customer_id' => $this->customer->id, 'name' => 'Ana', 'date_of_birth' => '2018-01-01']);
        $this->enrollment = Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
            'enrollment_date' => '2027-01-10', 'status' => 'active', 'day_of_payment' => 10,
        ]);
    }

    public function test_delinquency_counts_what_was_not_paid_within_30_days(): void
    {
        $this->paidInvoice('2026-06-10', '2026-06-10');
        $this->paidInvoice('2026-07-10', '2026-09-20'); // pago com 72 dias de atraso
        $this->invoice('2026-08-10', ['status' => 'canceled']); // cancelada não conta
        $this->invoice('2027-03-01'); // ainda dentro dos 30 dias: fora da conta

        $summary = app(DelinquencyRate::class)->summary();

        $this->assertSame(0.5, $summary['rate']);
        $this->assertSame(1000.0, $summary['due']);
        $this->assertSame(500.0, $summary['unpaid']);
    }

    public function test_projection_adds_open_invoices_estimated_tuition_bills_and_fixed_bills(): void
    {
        $this->paidInvoice('2026-06-10', '2026-06-10');
        $this->paidInvoice('2026-07-10', '2026-09-20');
        $this->paidInvoice('2027-03-10', '2027-03-10', ['billing_period_start' => '2027-03-01']);
        $this->invoice('2027-04-10', ['billing_period_start' => '2027-04-01']);

        $bills = app(Bills::class);
        $bills->create(['description' => 'Aluguel', 'amount' => 2000, 'due_date' => '2027-03-20', 'account_plan_id' => AccountPlan::idForKey('rent')]);
        $bills->create(['description' => 'Água', 'amount' => 100, 'due_date' => '2027-03-01', 'account_plan_id' => AccountPlan::idForKey('water')]);
        app(Recurrences::class)->generate(BillRecurrence::create([
            'description' => 'Internet', 'amount' => 300, 'frequency' => RecurrenceFrequency::Monthly, 'due_day' => 25,
            'starts_on' => '2027-03-01', 'is_active' => true, 'account_plan_id' => AccountPlan::idForKey('internet'),
        ]));

        $projection = app(CashFlow::class)->projection(6);

        // Saldo de hoje: 5000 iniciais + a mensalidade de março (paga por PIX na Cora)
        $this->assertSame(5500.0, $projection['opening']);
        $this->assertSame(0.5, $projection['rate']);
        $this->assertSame('2027-09-30', $projection['end']->toDateString());
        $this->assertSame(100.0, $projection['overdue_bills']);
        $this->assertSame(2500.0, $projection['estimated_tuition']); // maio a setembro, sem fatura ainda

        // Entradas: abril 500 + estimadas 2500. Saídas: água 100, aluguel 2000, internet 7 × 300
        $last = end($projection['points']);
        $this->assertSame(5500.0 + 3000 - 4200, $last['full']);
        $this->assertSame(5500.0 + 1500 - 4200, $last['expected']);

        $this->assertSame(2400.0, $projection['months']['2027-03']['out']);
        $this->assertSame(500.0, $projection['months']['2027-04']['in_full']);
        $this->assertSame(250.0, $projection['months']['2027-04']['in_expected']);
        $this->assertSame(2800.0, $projection['lowest_expected']['value']);
        $this->assertSame('2027-09-25', $projection['lowest_expected']['date']->toDateString());
        $this->assertNull($projection['first_negative_expected']);
    }

    public function test_monthly_result_groups_by_category_and_compares_with_last_year(): void
    {
        $this->paidInvoice('2026-12-10', '2026-12-10', ['amount' => 400, 'balance' => 400]);
        $this->paidInvoice('2027-01-10', '2027-01-10');

        $bills = app(Bills::class);
        $rent = $bills->create(['description' => 'Aluguel', 'amount' => 2000, 'due_date' => '2027-02-05', 'account_plan_id' => AccountPlan::idForKey('rent')])->first();
        $bills->pay($rent, ['paid_on' => '2027-02-05', 'financial_account_id' => $this->cora->id]);
        $salary = $bills->create(['description' => 'Salário', 'amount' => 1000, 'due_date' => '2027-02-05', 'account_plan_id' => AccountPlan::idForKey('salaries')])->first();
        $bills->pay($salary, ['paid_on' => '2027-02-05', 'financial_account_id' => $this->cora->id]);

        $movements = app(CashMovements::class);
        $movements->income(['financial_account_id' => $this->cora->id, 'date' => '2027-03-01', 'account_plan_id' => AccountPlan::idForKey('uniform'), 'description' => 'Uniformes', 'amount' => 120]);
        $movements->transfer($this->cora->id, FinancialAccount::firstOfKind(FinancialAccountKind::Cash)->id, '2027-03-02', 50);
        $movements->adjust($this->cora, '2027-03-03', 1000, 'Teste');

        $result = app(MonthlyResult::class)->forYear(2027);
        $income = collect($result['sections']['income']['rows'])->keyBy('label');
        $expense = collect($result['sections']['expense']['rows'])->keyBy('label');

        $this->assertSame(620.0, $result['sections']['income']['total']);
        $this->assertSame(500.0, $income['Mensalidades']['total']);
        $this->assertSame(400.0, $income['Mensalidades']['previous']);
        $this->assertSame(120.0, $income['Uniformes']['months'][3]);
        $this->assertSame(2000.0, $expense['Estrutura']['total']);
        $this->assertSame(1000.0, $expense['Pessoal']['months'][2]);
        $this->assertSame(-3000.0, $result['result']['months'][2]);
        $this->assertSame(620.0 - 3000, $result['result']['total']);
        $this->assertSame(400.0, $result['result']['previous']);

        $indicators = app(MonthlyResult::class)->indicators();
        $this->assertSame(3000.0, $indicators['cost_per_student']['value']); // fevereiro ÷ 1 matrícula
        $this->assertSame(round(1000 / 900, 4), $indicators['payroll_share']);
    }

    public function test_office_opens_the_reports_and_exports_the_result(): void
    {
        $user = User::factory()->create();
        $user->assignRole('secretary');
        $this->actingAs($user);
        $this->paidInvoice('2027-01-10', '2027-01-10');

        $this->get(CashFlowPage::getUrl())->assertOk()->assertSee('Previsão por mês');
        $this->get(MonthlyResultPage::getUrl())->assertOk()->assertSee('Mensalidades');
        Livewire::test(BillsOverviewWidget::class)->assertSee('Menor saldo previsto');
        Livewire::test(CashProjectionChart::class, ['months' => 3])->assertOk();

        Livewire::test(MonthlyResultPage::class)
            ->callAction('export')
            ->assertFileDownloaded('resultado-2027.xlsx');

        $teacher = User::factory()->create();
        $teacher->assignRole('teacher');
        $this->actingAs($teacher);
        $this->get(CashFlowPage::getUrl())->assertForbidden();
        $this->get(MonthlyResultPage::getUrl())->assertForbidden();
    }

    private function invoice(string $due, array $attributes = []): Invoice
    {
        return Invoice::create([
            'customer_id' => $this->customer->id, 'enrollment_id' => $this->enrollment->id,
            'issue_date' => $due, 'due_date' => $due, 'amount' => 500, 'balance' => 500, 'status' => 'open',
            'billing_type' => 'tuition', ...$attributes,
        ]);
    }

    private function paidInvoice(string $due, string $paidOn, array $attributes = []): Invoice
    {
        $invoice = $this->invoice($due, $attributes);
        InvoicePayment::create(['invoice_id' => $invoice->id, 'payment_date' => $paidOn, 'amount' => $invoice->amount, 'payment_method' => 'pix']);
        $invoice->update(['status' => 'paid', 'balance' => 0]);

        return $invoice;
    }
}

<?php

namespace Tests\Feature;

use App\Enums\Finance\BillSituation;
use App\Enums\Finance\BillStatus;
use App\Enums\Finance\MovementDirection;
use App\Enums\Finance\RecurrenceFrequency;
use App\Enums\Finance\SupplierKind;
use App\Filament\Resources\AccountPlans\AccountPlanResource;
use App\Filament\Resources\BillRecurrences\BillRecurrenceResource;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Bills\Pages\ManageBills;
use App\Filament\Resources\FinancialAccounts\FinancialAccountResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Mail\DueBillsDigest;
use App\Models\AccountPlan;
use App\Models\Bill;
use App\Models\BillRecurrence;
use App\Models\Company;
use App\Models\FinancialAccount;
use App\Models\Supplier;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Finance\Bills;
use App\Services\Finance\Recurrences;
use App\Support\Finance\FinanceDefaults;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceBillsTest extends TestCase
{
    use RefreshDatabase;

    private FinancialAccount $cora;

    private Supplier $landlord;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-15 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        Company::create(['name' => 'Escola', 'email' => 'escola@example.test']);

        $this->cora = FinancialAccount::query()->where('kind', 'bank')->firstOrFail();
        $this->cora->update(['opening_balance' => 1000, 'opening_date' => '2027-03-01']);
        $this->landlord = Supplier::create(['name' => 'Imobiliária Centro', 'kind' => SupplierKind::Supplier]);
    }

    public function test_migration_installs_the_school_chart_and_the_four_accounts(): void
    {
        $this->assertEqualsCanonicalizing(['cash', 'gateway', 'bank', 'card_machine'], FinancialAccount::pluck('kind')->map->value->all());
        $salaries = AccountPlan::query()->where('key', 'salaries')->first();
        $this->assertSame('Pessoal › Salários', $salaries->fullName());
        $this->assertNotNull(AccountPlan::idForKey('tuition'));

        // Rodar de novo não duplica nada
        FinanceDefaults::install();
        $this->assertSame(4, FinancialAccount::count());
        $this->assertSame(1, AccountPlan::query()->where('key', 'salaries')->count());
    }

    public function test_installments_split_the_total_and_fall_one_month_apart(): void
    {
        $bills = app(Bills::class)->create([
            'description' => 'Ar-condicionado', 'amount' => 100, 'due_date' => '2027-01-31',
            'account_plan_id' => AccountPlan::idForKey('maintenance'), 'supplier_id' => $this->landlord->id,
        ], 3);

        $this->assertSame(['33.34', '33.33', '33.33'], $bills->pluck('amount')->all());
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31'], $bills->map(fn (Bill $bill) => $bill->due_date->toDateString())->all());
        $this->assertSame(['1/3', '2/3', '3/3'], $bills->map->installmentLabel()->all());
        $this->assertCount(1, $bills->pluck('installment_group')->unique());
        $this->assertSame([BillSituation::Overdue, BillSituation::Overdue, BillSituation::Upcoming], $bills->map->situation()->all());
    }

    public function test_paying_records_the_outflow_and_undoing_brings_it_back(): void
    {
        $bill = $this->bill(['amount' => 250, 'due_date' => '2027-03-10']);

        app(Bills::class)->pay($bill, [
            'paid_on' => '2027-03-14', 'financial_account_id' => $this->cora->id, 'interest' => 5.5, 'discount' => 0.5,
        ]);

        $bill->refresh();
        $this->assertSame(BillStatus::Paid, $bill->status);
        $this->assertSame('255.00', $bill->paid_amount);
        $this->assertSame(MovementDirection::Out, $bill->movement->direction);
        $this->assertSame('Imobiliária Centro — Aluguel', $bill->movement->description);
        $this->assertSame(745.0, $this->cora->balance());
        $this->assertSame(1000.0, $this->cora->balance(today()->setDate(2027, 3, 13)));

        app(Bills::class)->undoPayment($bill);

        $this->assertSame(BillStatus::Open, $bill->refresh()->status);
        $this->assertNull($bill->movement);
        $this->assertSame(1000.0, $this->cora->balance());
    }

    public function test_canceled_bill_cannot_be_paid_until_reopened(): void
    {
        $bill = $this->bill();
        app(Bills::class)->cancel($bill, 'Cobrança em dobro');

        $this->assertSame(BillSituation::Canceled, $bill->refresh()->situation());
        $this->assertStringContainsString('Cobrança em dobro', $bill->notes);
        $this->assertThrows(fn () => app(Bills::class)->pay($bill, ['paid_on' => '2027-03-15', 'financial_account_id' => $this->cora->id]));

        app(Bills::class)->reopen($bill);
        $this->assertTrue($bill->refresh()->isOpen());
    }

    public function test_fixed_bills_are_generated_three_months_ahead_without_duplicates(): void
    {
        $rent = $this->recurrence(['due_day' => 31]);
        $thirteenth = $this->recurrence([
            'description' => '13º salário', 'amount' => 3000, 'frequency' => RecurrenceFrequency::Yearly,
            'due_day' => 20, 'due_month' => 12, 'account_plan_id' => AccountPlan::idForKey('thirteenth_vacation'),
        ]);

        $this->assertSame(4, app(Recurrences::class)->generate());
        $this->assertSame(0, app(Recurrences::class)->generate());

        $this->assertSame(
            ['2027-03-31', '2027-04-30', '2027-05-31', '2027-06-30'],
            $rent->bills()->orderBy('due_date')->get()->map(fn (Bill $bill) => $bill->due_date->toDateString())->all(),
        );
        $this->assertSame(0, $thirteenth->bills()->count());

        // Em setembro o horizonte chega a dezembro: aparece o 13º
        $this->travelTo('2027-09-01');
        app(Recurrences::class)->generate();
        $this->assertSame(['2027-12-20'], $thirteenth->bills()->get()->map(fn (Bill $bill) => $bill->due_date->toDateString())->all());
    }

    public function test_changing_a_fixed_bill_only_touches_open_bills_from_today_on(): void
    {
        $this->travelTo('2027-02-01');
        $rent = $this->recurrence(['due_day' => 10, 'starts_on' => '2027-02-01']);
        app(Recurrences::class)->generate();

        $this->travelTo('2027-03-15');
        $february = $rent->bills()->whereDate('due_date', '2027-02-10')->first();
        app(Bills::class)->pay($february, ['paid_on' => '2027-02-10', 'financial_account_id' => $this->cora->id]);
        $marchOverdue = $rent->bills()->whereDate('due_date', '2027-03-10')->first();

        $rent->update(['amount' => 2200, 'due_day' => 5]);
        app(Recurrences::class)->sync($rent);

        $this->assertSame('2000.00', $february->refresh()->amount);
        $this->assertSame('2000.00', $marchOverdue->refresh()->amount);
        $future = $rent->bills()->whereDate('due_date', '>', '2027-03-15')->orderBy('due_date')->get();
        $this->assertSame(['2027-04-05', '2027-05-05', '2027-06-05'], $future->map(fn (Bill $bill) => $bill->due_date->toDateString())->all());
        $this->assertSame(['2200.00'], $future->pluck('amount')->unique()->values()->all());

        $rent->update(['is_active' => false]);
        app(Recurrences::class)->sync($rent);
        $this->assertSame(0, $rent->bills()->open()->whereDate('due_date', '>=', today())->count());
        $this->assertSame(2, $rent->bills()->count());
    }

    public function test_daily_digest_goes_to_admin_and_office_only_when_something_is_due(): void
    {
        Mail::fake();
        $admin = $this->user('admin');
        $secretary = $this->user('secretary');
        $this->user('teacher');

        $this->artisan('finance:due-bills-digest')->assertSuccessful();
        Mail::assertNothingSent();

        $this->bill(['due_date' => '2027-03-10']);
        $this->bill(['description' => 'Internet', 'due_date' => '2027-03-20']);
        $this->bill(['description' => 'Fora da semana', 'due_date' => '2027-04-20']);

        $this->artisan('finance:due-bills-digest')->assertSuccessful();

        Mail::assertSent(DueBillsDigest::class, 2);
        Mail::assertSent(DueBillsDigest::class, fn (DueBillsDigest $mail) => $mail->hasTo($admin->email)
            && $mail->overdue->count() === 1 && $mail->upcoming->count() === 1);
        Mail::assertSent(DueBillsDigest::class, fn (DueBillsDigest $mail) => $mail->hasTo($secretary->email));
    }

    public function test_office_launches_installments_and_pays_from_the_screen(): void
    {
        $this->actingAs($this->user('secretary'));

        Livewire::test(ManageBills::class)
            ->callAction('create', [
                'description' => 'Brinquedos do parque', 'supplier_id' => $this->landlord->id,
                'account_plan_id' => AccountPlan::idForKey('teaching_material'), 'amount' => 900,
                'due_date' => '2027-03-20', 'split' => true, 'installments' => 3,
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(3, Bill::query()->where('description', 'Brinquedos do parque')->count());
        $first = Bill::query()->where('installment_number', 1)->first();

        Livewire::test(ManageBills::class)
            ->assertCanSeeTableRecords([$first])
            ->callAction(TestAction::make('pay')->table($first), [
                'paid_on' => '2027-03-15', 'financial_account_id' => $this->cora->id, 'interest' => 0, 'discount' => 0,
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(BillStatus::Paid, $first->refresh()->status);
        $this->assertSame(700.0, $this->cora->balance());
    }

    public function test_office_opens_every_finance_screen(): void
    {
        $this->actingAs($this->user('secretary'));
        $this->bill();
        app(Recurrences::class)->generate($this->recurrence());

        foreach ([
            BillResource::getUrl(),
            BillRecurrenceResource::getUrl(),
            FinancialAccountResource::getUrl(),
            FinancialAccountResource::getUrl('view', ['record' => $this->cora]),
            AccountPlanResource::getUrl(),
            SupplierResource::getUrl(),
            '/admin',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_teacher_has_no_access_to_bills(): void
    {
        $bill = $this->bill();
        $user = $this->user('teacher');
        Teacher::create(['name' => 'Professora', 'email' => $user->email, 'user_id' => $user->id]);
        $this->actingAs($user);

        $this->get(BillResource::getUrl())->assertForbidden();
        $this->get(route('bills.file', ['bill' => $bill, 'file' => 'anexo']))->assertForbidden();
    }

    private function bill(array $attributes = []): Bill
    {
        return app(Bills::class)->create([
            'description' => 'Aluguel', 'amount' => 2000, 'due_date' => '2027-03-10',
            'account_plan_id' => AccountPlan::idForKey('rent'), 'supplier_id' => $this->landlord->id,
            ...$attributes,
        ])->first();
    }

    private function recurrence(array $attributes = []): BillRecurrence
    {
        return BillRecurrence::create([
            'description' => 'Aluguel', 'amount' => 2000, 'frequency' => RecurrenceFrequency::Monthly,
            'due_day' => 10, 'starts_on' => '2027-03-01', 'is_active' => true,
            'account_plan_id' => AccountPlan::idForKey('rent'), 'supplier_id' => $this->landlord->id,
            ...$attributes,
        ]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}

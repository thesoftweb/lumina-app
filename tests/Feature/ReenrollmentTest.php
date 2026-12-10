<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\SchoolItemKind;
use App\Filament\Pages\Reenrollments;
use App\Filament\Resources\Enrollments\EnrollmentResource;
use App\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Level;
use App\Models\Plan;
use App\Models\SchoolItem;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\EnrollmentFee;
use App\Services\Asaas\ChargeOperations;
use App\Services\InvoiceService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Matrícula e rematrícula direto pela secretaria: lista de pendentes, formulário e taxa de matrícula. */
class ReenrollmentTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year2026;

    private AcademicYear $year2027;

    private Level $level;

    private Classroom $classroom2026;

    private Classroom $classroom2027;

    private Plan $plan2027;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));
        $this->seed(RolePermissionSeeder::class);
        $this->actingAsRole('secretary');

        $this->year2026 = AcademicYear::create(['description' => '2026', 'year' => 2026, 'is_default' => true, 'start_at' => '2026-02-01']);
        $this->year2027 = AcademicYear::create(['description' => '2027', 'year' => 2027, 'is_default' => false, 'start_at' => '2027-02-01']);

        $this->level = Level::create(['name' => 'Fundamental I']);
        $this->classroom2026 = Classroom::create(['name' => '2º A', 'level_id' => $this->level->id, 'academic_year_id' => $this->year2026->id]);
        $this->classroom2027 = Classroom::create(['name' => '3º A', 'grade_label' => '3º ano', 'level_id' => $this->level->id, 'academic_year_id' => $this->year2027->id]);
        $this->plan2027 = Plan::create([
            'academic_year_id' => $this->year2027->id, 'name' => 'Mensal 2027', 'base_amount' => 650,
            'discount_type' => 'percentage', 'discount_value' => 10, 'is_active' => true,
        ]);
        $this->classroom2027->plans()->attach($this->plan2027);
    }

    private function actingAsRole(string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);
    }

    private function student(string $name, string $document): Student
    {
        $customer = Customer::create(['name' => "Carla {$name}", 'document' => $document, 'phone' => '(83) 99876-5432']);

        return Student::create(['name' => $name, 'customer_id' => $customer->id, 'date_of_birth' => '2019-05-20', 'gender' => 'M']);
    }

    private function enroll(Student $student, AcademicYear $year, Classroom $classroom, EnrollmentStatus $status = EnrollmentStatus::Active): Enrollment
    {
        return Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
            'enrollment_date' => '2026-02-01', 'status' => $status->value,
        ]);
    }

    public function test_the_list_shows_who_still_has_to_reenroll(): void
    {
        $pending = $this->enroll($this->student('Lucas', '529.982.247-25'), $this->year2026, $this->classroom2026);

        $done = $this->student('Marina', '096.234.214-94');
        $doneBefore = $this->enroll($done, $this->year2026, $this->classroom2026);
        $this->enroll($done, $this->year2027, $this->classroom2027, EnrollmentStatus::Reserved);

        $left = $this->enroll($this->student('Pedro', '390.533.447-05'), $this->year2026, $this->classroom2026, EnrollmentStatus::Canceled);

        $page = Livewire::test(Reenrollments::class)
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$doneBefore, $left])
            ->assertTableActionHasUrl('reenroll', EnrollmentResource::getUrl('create', [
                'student_id' => $pending->student_id, 'academic_year_id' => $this->year2027->id,
            ]), $pending);

        $url = $page->instance()->getTable()->getAction('whatsapp')->record($pending)->getUrl();
        $this->assertStringStartsWith('https://wa.me/5583998765432?text=', $url);
        $this->assertStringContainsString('2027', rawurldecode($url));
    }

    public function test_a_matriculation_canceled_in_the_new_year_puts_the_student_back_on_the_list(): void
    {
        $student = $this->student('Lucas', '529.982.247-25');
        $previous = $this->enroll($student, $this->year2026, $this->classroom2026);
        $this->enroll($student, $this->year2027, $this->classroom2027, EnrollmentStatus::Canceled);

        Livewire::test(Reenrollments::class)->assertCanSeeTableRecords([$previous]);
    }

    public function test_teachers_do_not_see_the_list(): void
    {
        $this->actingAsRole('teacher');

        $this->get(Reenrollments::getUrl())->assertForbidden();
    }

    public function test_reenrolling_from_the_list_opens_the_form_filled_and_links_the_previous_year(): void
    {
        $student = $this->student('Lucas', '529.982.247-25');
        $previous = $this->enroll($student, $this->year2026, $this->classroom2026);

        Livewire::withQueryParams(['student_id' => $student->id, 'academic_year_id' => $this->year2027->id])
            ->test(CreateEnrollment::class)
            ->assertSchemaStateSet([
                'student_id' => $student->id, 'academic_year_id' => $this->year2027->id,
                'status' => EnrollmentStatus::Reserved, 'new_student' => false,
            ])
            ->fillForm([
                'classroom_id' => $this->classroom2027->id, 'plan_id' => $this->plan2027->id,
                'day_of_payment' => 10, 'apply_plan_discount' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $enrollment = Enrollment::query()->where('academic_year_id', $this->year2027->id)->sole();
        $this->assertSame($previous->id, $enrollment->previous_enrollment_id);
        $this->assertSame($student->customer_id, $enrollment->customer_id);
        $this->assertSame(EnrollmentStatus::Reserved, $enrollment->status);
        $this->assertEqualsWithDelta(585.0, $enrollment->tuitionBreakdown()['final_amount'], 0.001);
    }

    public function test_the_form_marks_newcomers_and_asks_the_reason_of_a_negotiated_discount(): void
    {
        $returning = $this->student('Lucas', '529.982.247-25');
        $this->enroll($returning, $this->year2026, $this->classroom2026);
        $newcomer = $this->student('Bia', '096.234.214-94');

        Livewire::withQueryParams(['student_id' => $newcomer->id, 'academic_year_id' => $this->year2027->id])
            ->test(CreateEnrollment::class)
            ->assertSchemaStateSet(['new_student' => true]);

        Livewire::test(CreateEnrollment::class)
            ->fillForm(['academic_year_id' => $this->year2027->id, 'student_id' => $returning->id])
            ->assertSchemaStateSet(['new_student' => false, 'status' => EnrollmentStatus::Reserved])
            ->fillForm([
                'classroom_id' => $this->classroom2027->id, 'plan_id' => $this->plan2027->id, 'day_of_payment' => 10,
                'use_custom_discount' => true, 'discount_type' => 'fixed', 'discount_value' => 50,
            ])
            ->call('create')
            ->assertHasFormErrors(['discount_reason'])
            // Trocar para um novato marca a primeira matrícula e desfaz o desconto
            ->fillForm(['student_id' => $newcomer->id])
            ->assertSchemaStateSet(['new_student' => true, 'use_custom_discount' => false]);
    }

    public function test_contacts_are_registered_and_whoever_will_not_return_leaves_the_open_list(): void
    {
        $lucas = $this->enroll($this->student('Lucas', '529.982.247-25'), $this->year2026, $this->classroom2026);
        $marina = $this->enroll($this->student('Marina', '096.234.214-94'), $this->year2026, $this->classroom2026);

        $page = Livewire::test(Reenrollments::class)
            ->callTableAction('contact', $lucas, ['channel' => 'phone', 'outcome' => 'talking', 'next_contact_at' => '2026-12-15', 'notes' => 'Vai conversar em casa'])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Contato registrado');

        // Desistência exige o motivo
        $page->callTableAction('contact', $marina, ['channel' => 'whatsapp', 'outcome' => 'declined'])
            ->assertHasTableActionErrors(['notes' => 'required']);

        Livewire::test(Reenrollments::class)
            ->callTableAction('contact', $marina, ['channel' => 'whatsapp', 'outcome' => 'declined', 'notes' => 'Mudança de cidade']);

        Livewire::test(Reenrollments::class)
            ->assertCanSeeTableRecords([$lucas])
            ->assertCanNotSeeTableRecords([$marina])
            ->assertSee('Em conversa')
            ->assertSee('15/12/2026')
            ->filterTable('situation', 'declined')
            ->assertCanSeeTableRecords([$marina])
            ->assertCanNotSeeTableRecords([$lucas])
            ->filterTable('situation', 'due')
            ->assertCanNotSeeTableRecords([$lucas, $marina]);

        $this->travel(6)->days();

        Livewire::test(Reenrollments::class)
            ->filterTable('situation', 'due')
            ->assertCanSeeTableRecords([$lucas])
            ->mountTableAction('contact', $lucas)
            ->assertMountedActionModalSee('Vai conversar em casa');

        $this->assertDatabaseHas('reenrollment_contacts', [
            'enrollment_id' => $marina->id, 'academic_year_id' => $this->year2027->id, 'outcome' => 'declined', 'notes' => 'Mudança de cidade',
        ]);
    }

    private function fee(float $amount, array $attributes = []): SchoolItem
    {
        return SchoolItem::create([
            'academic_year_id' => $this->year2027->id, 'kind' => SchoolItemKind::EnrollmentFee,
            'name' => "Taxa {$amount}", 'amount' => $amount, ...$attributes,
        ]);
    }

    public function test_enrollment_fee_comes_from_the_default_values_and_is_fixed_for_newcomers(): void
    {
        $this->fee(250);
        $this->fee(280, ['level_id' => $this->level->id]);
        $this->fee(300, ['level_id' => $this->level->id, 'grade_label' => '3º ano']);
        $this->fee(999, ['level_id' => $this->level->id, 'grade_label' => '4º ano']);
        $this->fee(888, ['level_id' => $this->level->id, 'grade_label' => '3º ano', 'is_active' => false]);

        $fee = app(EnrollmentFee::class);
        $newcomer = $this->enroll($this->student('Bia', '096.234.214-94'), $this->year2027, $this->classroom2027);
        $newcomer->update(['new_student' => true]);

        $this->assertSame(300.0, $fee->configured($newcomer), 'o valor da série vale mais que o do nível e o geral');
        $this->assertTrue($fee->isFixed($newcomer));
        $this->assertSame(300.0, $fee->resolve($newcomer, 150.0), 'o valor informado é ignorado para novato');

        $returning = $this->enroll($this->student('Lucas', '529.982.247-25'), $this->year2027, $this->classroom2027);
        $returning->update(['new_student' => false]);

        $this->assertFalse($fee->isFixed($returning));
        $this->assertSame(150.0, $fee->resolve($returning, 150.0));
    }

    public function test_the_fee_action_charges_the_configured_fee_for_a_newcomer(): void
    {
        $this->fee(300);
        $enrollment = $this->enroll($this->student('Bia', '096.234.214-94'), $this->year2027, $this->classroom2027, EnrollmentStatus::Reserved);
        $enrollment->update(['new_student' => true]);

        $this->mock(ChargeOperations::class, fn ($mock) => $mock->shouldReceive('createInvoice')->once()->andReturnUsing(fn (\Closure $create) => $create()));
        $this->partialMock(InvoiceService::class, fn ($mock) => $mock->shouldReceive('createEnrollmentInvoiceFromEnrollment')->once()
            ->withArgs(fn (Enrollment $billed, float $amount): bool => $billed->is($enrollment) && $amount === 300.0)
            ->andReturn((new Invoice)->forceFill(['id' => 1])));

        Livewire::test(ViewEnrollment::class, ['record' => $enrollment->id])
            ->mountAction('createEnrollmentInvoice')
            ->assertActionDataSet(['enrollment_amount' => 300.0])
            ->setActionData(['enrollment_amount' => 10])
            ->callMountedAction()
            ->assertHasNoActionErrors();
    }

    public function test_the_public_pre_enrollment_is_gone(): void
    {
        auth()->logout();

        $this->get('/')->assertOk()->assertDontSee('Pré-matrícula')->assertDontSee('pre-matricula');
        $this->get('/pre-matricula/2027')->assertRedirect('/');
        $this->get('/pre-matricula/2027/rematricula/abc123')->assertRedirect('/');
    }
}

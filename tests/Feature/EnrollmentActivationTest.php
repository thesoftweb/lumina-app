<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Filament\Resources\Enrollments\Pages\ListEnrollments;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EnrollmentActivationTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    private Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(10, 0));
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('secretary');
        $this->actingAs($user);

        $this->year = AcademicYear::create(['description' => '2027', 'year' => 2027, 'is_default' => false, 'start_at' => '2027-02-08']);
        $level = Level::create(['name' => 'Fundamental I']);
        $this->classroom = Classroom::create(['name' => '3º A', 'level_id' => $level->id, 'academic_year_id' => $this->year->id]);
    }

    public function test_only_the_reserved_enrollments_become_active(): void
    {
        $reserved = $this->enroll('Lucas', '529.982.247-25', EnrollmentStatus::Reserved);
        $other = $this->enroll('Marina', '096.234.214-94', EnrollmentStatus::Reserved);
        $canceled = $this->enroll('Bia', '111.444.777-35', EnrollmentStatus::Canceled);
        $untouched = $this->enroll('Davi', '123.456.789-09', EnrollmentStatus::Reserved);

        Livewire::test(ListEnrollments::class)
            ->selectTableRecords([$reserved, $other, $canceled])
            ->mountAction(TestAction::make('activate')->table()->bulk())
            ->assertMountedActionModalSee('2 de 3 selecionada(s)')
            ->assertMountedActionModalSee('08/02/2027')
            ->callMountedAction()
            ->assertNotified('2 matrícula(s) ativada(s)');

        $this->assertSame(EnrollmentStatus::Active, $reserved->fresh()->status);
        $this->assertSame(EnrollmentStatus::Active, $other->fresh()->status);
        $this->assertSame(EnrollmentStatus::Canceled, $canceled->fresh()->status);
        $this->assertSame(EnrollmentStatus::Reserved, $untouched->fresh()->status, 'o que não foi selecionado não muda');
    }

    private function enroll(string $name, string $document, EnrollmentStatus $status): Enrollment
    {
        $customer = Customer::create(['name' => "Responsável {$name}", 'document' => $document]);
        $student = Student::create(['name' => $name, 'customer_id' => $customer->id, 'date_of_birth' => '2019-05-20', 'gender' => 'M']);

        return Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $this->classroom->id, 'academic_year_id' => $this->year->id,
            'enrollment_date' => '2026-12-01', 'status' => $status->value,
        ]);
    }
}

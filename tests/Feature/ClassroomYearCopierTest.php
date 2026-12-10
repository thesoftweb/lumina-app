<?php

namespace Tests\Feature;

use App\Filament\Resources\AcademicYears\Pages\ViewAcademicYear;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Level;
use App\Models\Plan;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Academic\ClassroomYearCopier;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Turmas de 2027 copiadas das de 2026. */
class ClassroomYearCopierTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year2026;

    private AcademicYear $year2027;

    private Classroom $infantil2026;

    private Classroom $ballet2026;

    private Plan $infantil2027Plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 10, 27)->setTime(10, 0));
        $this->seed(RolePermissionSeeder::class);

        $secretary = User::factory()->create();
        $secretary->assignRole('secretary');
        $this->actingAs($secretary);

        $this->year2026 = AcademicYear::create(['description' => '2026.1', 'year' => 2026, 'is_default' => true]);
        $this->year2027 = AcademicYear::create(['description' => '2027.1', 'year' => 2027]);

        $infantil = Level::create(['name' => 'ED INFANTIL']);
        $this->infantil2026 = Classroom::create(['name' => 'INFANTIL 3', 'grade_label' => 'Infantil 3', 'school_days' => 200, 'level_id' => $infantil->id, 'academic_year_id' => $this->year2026->id]);
        $this->infantil2026->plans()->attach([$this->plan('MENSALIDADE INFANTIL', 225, $this->year2026)->id, $this->plan('BOLSA INFANTIL 30%', 225, $this->year2026)->id]);
        $this->infantil2026->subjects()->attach(Subject::create(['name' => 'Linguagem'])->id, ['workload_hours' => 120]);
        $this->infantil2026->teachers()->attach(Teacher::create(['name' => 'Juliana'])->id);

        $this->ballet2026 = Classroom::create(['name' => 'BALLET', 'level_id' => Level::create(['name' => 'EXTRA'])->id, 'academic_year_id' => $this->year2026->id]);

        $this->infantil2027Plan = $this->plan('MENSALIDADE INFANTIL', 235, $this->year2027);
    }

    public function test_copier_creates_the_selected_classrooms_in_the_new_year_without_touching_the_old_ones(): void
    {
        $result = app(ClassroomYearCopier::class)->copy($this->year2026, $this->year2027, [$this->infantil2026->id]);

        $copy = $result['created']->sole();
        $this->assertSame('INFANTIL 3', $copy->name);
        $this->assertSame($this->year2027->id, $copy->academic_year_id);
        $this->assertSame('Infantil 3', $copy->grade_label);
        $this->assertSame(200, (int) $copy->school_days);
        $this->assertEquals(120, $copy->classroomSubjects()->sole()->workload_hours);
        $this->assertSame([$this->infantil2027Plan->id], $copy->plans()->pluck('plans.id')->all(), 'só o plano de 2027 com o mesmo nome');
        $this->assertSame(0, $copy->teachers()->count(), 'professores não são copiados');
        $this->assertSame(['BOLSA INFANTIL 30% (INFANTIL 3)'], $result['missing_plans']);

        $this->assertSame(2, $this->infantil2026->plans()->count(), 'a turma de 2026 não muda');
        $this->assertFalse(Classroom::query()->where('academic_year_id', $this->year2027->id)->where('name', 'BALLET')->exists());

        // Rodar de novo não duplica
        $again = app(ClassroomYearCopier::class)->copy($this->year2026, $this->year2027, [$this->infantil2026->id]);
        $this->assertTrue($again['created']->isEmpty());
        $this->assertSame(['INFANTIL 3'], $again['skipped']);
    }

    public function test_copy_action_on_the_academic_year_page(): void
    {
        Livewire::test(ViewAcademicYear::class, ['record' => $this->year2027->id])
            ->callAction('copyClassrooms', ['source_id' => $this->year2026->id, 'classroom_ids' => [$this->infantil2026->id]])
            ->assertHasNoActionErrors();

        $this->assertSame(['INFANTIL 3'], Classroom::query()->where('academic_year_id', $this->year2027->id)->pluck('name')->all());
    }

    private function plan(string $name, float $amount, AcademicYear $year): Plan
    {
        return Plan::create(['academic_year_id' => $year->id, 'name' => $name, 'base_amount' => $amount, 'discount_type' => 'none', 'is_active' => true]);
    }
}

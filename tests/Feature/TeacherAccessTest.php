<?php

namespace Tests\Feature;

use App\Filament\Pages\ChangePassword;
use App\Filament\Pages\Gradebook;
use App\Filament\Pages\ReportCards;
use App\Filament\Pages\TakeAttendance;
use App\Filament\Resources\Teachers\Pages\CreateTeacher;
use App\Filament\Resources\Teachers\Pages\EditTeacher;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\Teachers\TeacherAccess;
use App\Support\TeacherPanel;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class TeacherAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private AcademicYear $year;

    private Classroom $classroom;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-10 10:00:00');
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['name' => 'Escola', 'email' => 'escola@example.test']);
        $old = AcademicYear::create(['description' => '2025', 'year' => 2025, 'start_at' => '2025-02-01']);
        $this->year = AcademicYear::create(['description' => '2026', 'year' => 2026, 'start_at' => '2026-02-02', 'is_default' => true]);

        $this->classroom = Classroom::create(['name' => '2º Ano A', 'level_id' => 1, 'academic_year_id' => $this->year->id]);
        Classroom::create(['name' => '1º Ano A', 'level_id' => 1, 'academic_year_id' => $old->id]);

        foreach (['Português', 'Matemática', 'Inglês'] as $subject) {
            $subjectId = DB::table('subjects')->insertGetId(['name' => $subject, 'code' => mb_substr($subject, 0, 3), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('classroom_subject')->insert(['classroom_id' => $this->classroom->id, 'subject_id' => $subjectId, 'created_at' => now(), 'updated_at' => now()]);
        }

        $customer = Customer::create(['name' => 'Responsável', 'document' => '123.456.789-01']);
        $student = Student::create(['customer_id' => $customer->id, 'name' => 'Aluno Teste', 'date_of_birth' => '2018-05-01']);
        $this->enrollment = Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $this->classroom->id, 'academic_year_id' => $this->year->id,
            'enrollment_date' => '2026-02-01', 'status' => 'active',
        ]);
    }

    public function test_regent_teacher_gets_every_subject_except_the_specialists(): void
    {
        [$regentUser, $regent] = $this->teacher('Regente', 'regente@example.test');
        $regent->classrooms()->attach($this->classroom);

        [$specialistUser, $specialist] = $this->teacher('Especialista', 'ingles@example.test');
        $english = ClassroomSubject::query()->whereHas('subject', fn ($query) => $query->where('name', 'Inglês'))->sole();
        $specialist->classroomSubjects()->attach($english);

        $subjectsOf = fn (User $user): array => TeacherPanel::classroomSubjects($user)->get()->pluck('subject.name')->sort()->values()->all();

        $this->assertSame(['Matemática', 'Português'], $subjectsOf($regentUser));
        $this->assertSame(['Inglês'], $subjectsOf($specialistUser));

        // Quem tem só uma disciplina também enxerga a turma (chamada, diário, alunos)
        $this->assertSame([$this->classroom->id], TeacherPanel::classroomIds($specialistUser));
        $this->assertTrue($specialistUser->can('view', $this->enrollment->student));
    }

    public function test_only_classrooms_of_the_current_year_in_daily_work_but_report_cards_keep_history(): void
    {
        [$user, $teacher] = $this->teacher('Professora', 'prof@example.test');
        $teacher->classrooms()->attach(Classroom::query()->pluck('id'));
        $this->actingAs($user);

        $this->assertSame(['2º Ano A'], TeacherPanel::classrooms($user)->pluck('name')->all());
        $this->assertCount(2, TeacherPanel::classroomIds($user, currentYearOnly: false));

        // Uma turma só no ano: a chamada já abre nela
        Livewire::test(TakeAttendance::class)
            ->assertSet('classroomId', $this->classroom->id)
            ->assertSee('Aluno Teste');

        Livewire::test(Gradebook::class)->assertOk();
        Livewire::test(ReportCards::class)->assertOk();
    }

    public function test_office_creates_the_teacher_with_access_and_a_temporary_password(): void
    {
        $this->actingAs($this->office());

        Livewire::test(CreateTeacher::class)
            ->fillForm([
                'name' => 'Nova Professora', 'email' => 'Nova@Example.test',
                'grant_access' => true, 'classrooms' => [$this->classroom->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Professor cadastrado com acesso ao painel');

        $teacher = Teacher::query()->where('name', 'Nova Professora')->sole();
        $user = $teacher->user;
        $this->assertSame('nova@example.test', $user->email);
        $this->assertTrue($user->hasRole('teacher'));
        $this->assertTrue($user->must_change_password);
        $this->assertSame($this->company->id, $user->company_id);
        $this->assertSame([$this->classroom->id], TeacherPanel::classroomIds($user));
        $this->assertSame('Senha provisória', TeacherAccess::status($teacher));

        // E-mail de outro usuário não pode virar login
        Livewire::test(CreateTeacher::class)
            ->fillForm(['name' => 'Outra', 'email' => 'secretaria@example.test', 'grant_access' => true])
            ->call('create')
            ->assertHasErrors(['data.email']);
        $this->assertFalse(Teacher::query()->where('name', 'Outra')->exists());
    }

    public function test_office_resets_password_blocks_and_unblocks_access(): void
    {
        [$user, $teacher] = $this->teacher('Professora', 'prof@example.test');
        $this->actingAs($this->office());

        Livewire::test(EditTeacher::class, ['record' => $teacher->getRouteKey()])
            ->callAction('resetPassword')
            ->assertNotified('Nova senha gerada');
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertFalse(Hash::check('password', $user->fresh()->password));

        Livewire::test(EditTeacher::class, ['record' => $teacher->getRouteKey()])->callAction('blockAccess');
        $this->assertFalse($user->fresh()->canAccessPanel(Filament::getPanel('admin')));
        $this->assertSame('Bloqueado', TeacherAccess::status($teacher->fresh()));

        Livewire::test(EditTeacher::class, ['record' => $teacher->getRouteKey()])->callAction('unblockAccess');
        $this->assertTrue($user->fresh()->canAccessPanel(Filament::getPanel('admin')));

        // Mudar o e-mail no cadastro muda o login
        Livewire::test(EditTeacher::class, ['record' => $teacher->getRouteKey()])
            ->fillForm(['email' => 'novo-login@example.test'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('novo-login@example.test', $user->fresh()->email);
    }

    public function test_temporary_password_must_be_changed_before_using_the_panel(): void
    {
        [$user, $teacher] = $this->teacher('Professora', 'prof@example.test');
        $password = app(TeacherAccess::class)->resetPassword($teacher);
        $this->actingAs($user->fresh());

        $this->get('/admin')->assertRedirect(ChangePassword::getUrl());
        $this->get(ChangePassword::getUrl())->assertOk()->assertSee('senha provisória');

        Livewire::test(ChangePassword::class)
            ->fillForm(['password' => 'minha-senha-nova', 'password_confirmation' => 'minha-senha-nova'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('minha-senha-nova', $user->fresh()->password));
        $this->assertNotSame($password, 'minha-senha-nova');
        $this->actingAs($user->fresh())->get('/admin')->assertOk();
    }

    public function test_login_page_offers_password_reset(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee(Filament::getPanel('admin')->getRequestPasswordResetUrl(), escape: false);
        $this->get(Filament::getPanel('admin')->getRequestPasswordResetUrl())->assertOk();
    }

    public function test_attendance_cannot_be_taken_in_the_future_or_in_a_closed_term(): void
    {
        [$user, $teacher] = $this->teacher('Professora', 'prof@example.test');
        $teacher->classrooms()->attach($this->classroom);
        $this->actingAs($user);

        Livewire::test(TakeAttendance::class)
            ->set('date', '2026-06-11')
            ->assertSet('dateError', 'Não é possível lançar chamada em data futura.')
            ->call('save');
        $this->assertSame(0, Attendance::count());

        Livewire::test(TakeAttendance::class)
            ->set('date', '2026-01-20')
            ->assertSet('dateError', 'A data é anterior ao início do ano letivo (02/02/2026).');

        Term::create(['name' => '1º Bimestre', 'year' => 2026, 'order' => 1, 'start_date' => '2026-02-02', 'end_date' => '2026-04-30', 'closed_at' => now()]);

        Livewire::test(TakeAttendance::class)
            ->set('date', '2026-04-15')
            ->assertSee('Aluno Teste')
            ->assertSee('está fechado')
            ->call('save')
            ->assertNotified('Chamada não salva');
        $this->assertSame(0, Attendance::count());

        Livewire::test(TakeAttendance::class)
            ->set('date', '2026-06-10')
            ->call('save')
            ->assertNotified('Frequência registrada');
        $this->assertSame(1, Attendance::count());
    }

    /** @return array{0: User, 1: Teacher} */
    private function teacher(string $name, string $email): array
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'company_id' => $this->company->id]);
        $user->assignRole('teacher');

        return [$user, Teacher::create(['name' => $name, 'email' => $email, 'user_id' => $user->id])];
    }

    private function office(): User
    {
        $user = User::create(['name' => 'Secretaria', 'email' => 'secretaria@example.test', 'password' => 'password', 'company_id' => $this->company->id]);
        $user->assignRole('secretary');

        return $user;
    }
}

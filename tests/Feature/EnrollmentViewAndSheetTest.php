<?php

namespace Tests\Feature;

use App\Filament\Resources\Enrollments\EnrollmentResource;
use App\Filament\Resources\Enrollments\Pages\EditEnrollment;
use App\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Models\AcademicYear;
use App\Models\City;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\Plan;
use App\Models\State;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EnrollmentViewAndSheetTest extends TestCase
{
    use RefreshDatabase;

    private Enrollment $enrollment;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        // Estados e cidades usam o código IBGE da UF (PB = 25) em customers.state e cities.state_id.
        State::forceCreate(['id' => 12, 'code' => 25, 'name' => 'Paraíba', 'abbreviation' => 'PB']);
        State::forceCreate(['id' => 25, 'code' => 51, 'name' => 'Mato Grosso', 'abbreviation' => 'MT']);
        $city = City::forceCreate(['code' => 2513703, 'name' => 'Santa Rita', 'state_id' => 25]);

        $customer = Customer::create([
            'name' => 'Maria Responsável', 'document' => '096.234.214-94',
            'phone' => '(83) 99999-0000', 'address' => 'Rua das Flores', 'address_number' => '10',
            'neighborhood' => 'Centro', 'postal_code' => '58000-000', 'state' => '25', 'city_id' => $city->id,
        ]);
        $this->student = Student::create([
            'name' => 'Ana Clara', 'customer_id' => $customer->id, 'date_of_birth' => '2015-03-10',
            'gender' => 'F', 'affiliation_1' => 'Maria Responsável', 'degree_of_kinship' => 'mãe',
            'state_of_birth' => '25', 'city_of_birth' => 'Santa Rita',
        ]);
        $classroom = Classroom::create(['name' => 'Turma A', 'level_id' => Level::create(['name' => 'Fundamental'])->id]);
        $year = AcademicYear::create(['description' => '2026.1', 'year' => 2026, 'is_default' => true]);
        $plan = Plan::create([
            'name' => 'Mensal', 'base_amount' => 100, 'has_discount' => false,
            'discount_type' => 'none', 'discount_value' => 0, 'final_value' => 100, 'is_active' => true,
        ]);
        $classroom->plans()->attach($plan);

        $this->enrollment = Enrollment::create([
            'student_id' => $this->student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $year->id,
            'plan_id' => $plan->id, 'enrollment_date' => '2026-02-01', 'status' => 'active', 'day_of_payment' => 10,
            'use_custom_discount' => true, 'discount_type' => 'percentage', 'discount_value' => 10,
            'doc_historical_delivered' => true, 'doc_photo_3x4_delivered' => true,
        ]);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create(['name' => 'Secretária Teste']);
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    public function test_view_page_shows_summary_tabs_and_actions(): void
    {
        $this->actingAsRole('admin');

        Livewire::test(ViewEnrollment::class, ['record' => $this->enrollment->id])
            ->assertOk()
            ->assertSee('Ana Clara')
            ->assertSee('Matrícula nº '.$this->enrollment->number())
            ->assertSee(['Aluno', 'Responsável', 'Financeiro', 'Faturas'])
            ->assertSee('2 de 6 entregues')
            ->assertSee('90,00')
            ->assertSee('10% (personalizado)')
            ->assertActionExists('printEnrollmentSheet')
            ->assertActionExists('edit')
            ->assertActionExists('createTuitionInvoice');
    }

    public function test_edit_page_is_organized_in_tabs_and_ignores_its_own_enrollment(): void
    {
        $this->actingAsRole('admin');

        Livewire::test(EditEnrollment::class, ['record' => $this->enrollment->id])
            ->assertSee(['Aluno e período', 'Matrícula', 'Pagamento', 'Documentos'])
            ->assertDontSee('Matrícula bloqueada')
            ->assertActionExists('view')
            ->assertActionExists('printEnrollmentSheet')
            ->fillForm(['day_of_payment' => 15])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(15, (int) $this->enrollment->fresh()->day_of_payment);
    }

    public function test_sheet_is_ready_to_print_and_sign(): void
    {
        $this->actingAsRole('secretary');

        $this->get(route('enrollments.sheet', ['enrollment' => $this->enrollment, 'print' => 1]))
            ->assertOk()
            ->assertSee('Ficha de matrícula')
            ->assertSee('Nº <strong>'.$this->enrollment->number().'</strong>', false)
            ->assertSee(['Ana Clara', '10/03/2015', 'Turma A', 'Fundamental', '2026.1', 'Maria Responsável', 'Mãe'])
            ->assertSee('Santa Rita - PB')
            ->assertSee('Rua das Flores, 10 - Centro - Santa Rita/PB - CEP 58000-000')
            ->assertSee(['Mensal', '90,00', 'Todo dia 10'])
            ->assertSee('Documentos entregues (2 de 6)')
            ->assertSee(['Responsável legal · CPF 096.234.214-94', 'Secretaria escolar'])
            ->assertSee('por Secretária Teste')
            ->assertSee('window.print()', false);
    }

    public function test_sheet_header_and_signature_use_the_company_identity(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('company-logos/logo.png', UploadedFile::fake()->image('logo.png', 10, 10)->getContent());
        Company::create([
            'name' => 'Escola Ceci', 'email' => 'escola@example.test', 'tax_id' => '11.222.333/0001-81',
            'inep_code' => '25012345', 'address' => 'Av. Principal', 'address_number' => '100', 'neighborhood' => 'Centro',
            'city_id' => City::where('code', 2513703)->value('id'), 'postal_code' => '58300-000',
            'logo_path' => 'company-logos/logo.png', 'document_signer_name' => 'Joana Diretora', 'document_signer_role' => 'Diretora',
        ]);
        $this->actingAsRole('secretary');

        $this->get(route('enrollments.sheet', ['enrollment' => $this->enrollment]))
            ->assertOk()
            ->assertSee('src="data:image/png;base64,', false)
            ->assertSee('CNPJ 11.222.333/0001-81 · INEP 25012345')
            ->assertSee('Av. Principal, 100 - Centro - Santa Rita/PB - CEP 58300-000')
            ->assertSee('Local e data: Santa Rita/PB,')
            ->assertSee(['Joana Diretora', 'Diretora · Escola Ceci'])
            ->assertDontSee('Secretaria escolar');
    }

    public function test_contract_fills_the_parties_and_clauses_from_the_enrollment(): void
    {
        Company::create([
            'name' => 'Escola Ceci', 'email' => 'escola@example.test', 'tax_id' => '11.222.333/0001-81', 'inep_code' => '25012345',
            'address' => 'Av. Principal', 'address_number' => '100', 'neighborhood' => 'Centro',
            'city_id' => City::where('code', 2513703)->value('id'), 'postal_code' => '58300-000',
            'document_signer_name' => 'Joana Diretora', 'document_signer_role' => 'Diretora',
        ]);
        $this->enrollment->academicYear->update(['end_at' => '2026-12-18']);
        $this->actingAsRole('secretary');

        $this->get(route('enrollments.contract', ['enrollment' => $this->enrollment, 'print' => 1]))
            ->assertOk()
            ->assertSee(['Contrato de Matrícula Escolar', 'Ano letivo 2026.1 · Matrícula nº '.$this->enrollment->number()])
            ->assertSee('<strong>Escola Ceci</strong>, inscrita no CNPJ sob o nº 11.222.333/0001-81, código INEP 25012345, com sede em Av. Principal, 100 - Centro - Santa Rita/PB - CEP 58300-000, doravante denominada simplesmente <strong>"ESCOLA"</strong>.', false)
            ->assertSee('<strong>Maria Responsável</strong>, CPF 096.234.214-94, residente em Rua das Flores, 10 - Centro - Santa Rita/PB - CEP 58000-000, telefone (83) 99999-0000, responsável legal da aluna indicada abaixo', false)
            ->assertSee('<strong>Ana Clara</strong>, filha de <strong>Maria Responsável</strong>, nascida em 10/03/2015, matriculada em <strong>Fundamental – Turma A</strong>.', false)
            ->assertSee('referentes ao ano letivo de <strong>2026.1</strong>', false)
            ->assertSee("contrata o plano denominado <strong>Mensal</strong>, constante na tabela de preços vigente, com mensalidade de <strong>R\$\u{a0}90,00</strong> (noventa reais) e vencimento todo dia <strong>10</strong>, com vigência até 18/12/2026.", false)
            ->assertSee('A matrícula foi formalizada em <strong>01/02/2026</strong>. A aluna compromete-se', false)
            ->assertSee('antecedência mínima de 30 (trinta) dias.')
            ->assertDontSee('suspender as atividades')
            ->assertSee('Santa Rita/PB, ______ de')
            ->assertSee(['Responsável legal · CPF 096.234.214-94', 'Joana Diretora', 'Diretora · Escola Ceci', 'por Secretária Teste'])
            ->assertDontSee('N/A')
            ->assertSee('window.print()', false);
    }

    public function test_contract_requires_an_authorized_user(): void
    {
        $url = route('enrollments.contract', ['enrollment' => $this->enrollment]);

        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));

        $this->actingAsRole('teacher');
        $this->get($url)->assertForbidden();
    }

    public function test_global_search_finds_enrollments_by_student_name(): void
    {
        $this->actingAsRole('admin');

        $results = EnrollmentResource::getGlobalSearchResults('Ana');

        $this->assertCount(1, $results);
        $this->assertSame('Ana Clara', (string) $results->first()->title);
        $this->assertSame(['Turma' => 'Turma A', 'Ano letivo' => '2026.1'], $results->first()->details);
    }

    public function test_sheet_requires_an_authorized_user(): void
    {
        $url = route('enrollments.sheet', ['enrollment' => $this->enrollment]);

        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));

        $this->actingAsRole('teacher');
        $this->get($url)->assertForbidden();
    }
}

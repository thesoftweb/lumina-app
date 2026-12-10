<?php

namespace Tests\Feature;

use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\ContractClauses;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Cláusulas do contrato de matrícula editáveis pela escola. */
class ContractClausesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);

        $this->company = Company::create(['name' => 'Colégio Teste', 'email' => 'contato@colegio.test']);

        $customer = Customer::create(['name' => 'Carla <b>Souza</b>', 'document' => '529.982.247-25']);
        $student = Student::create(['name' => 'Marina Souza', 'customer_id' => $customer->id, 'date_of_birth' => '2019-05-20', 'gender' => 'F']);
        $classroom = Classroom::create(['name' => '3º A', 'level_id' => Level::create(['name' => 'Fundamental I'])->id]);
        $this->enrollment = Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $classroom->id, 'enrollment_date' => '2026-12-01', 'status' => 'reserved',
        ]);
    }

    public function test_the_default_clauses_are_used_until_the_school_writes_its_own(): void
    {
        $this->contract()
            ->assertSee('Das obrigações')
            ->assertSee('A aluna compromete-se')
            ->assertSee('antecedência mínima de 30')
            // A lei não permite penalidade pedagógica por inadimplência (Lei 9.870/1999, art. 6º)
            ->assertDontSee('suspender')
            ->assertSee('01/12/2026')
            ->assertDontSee('{do_aluno}');
    }

    public function test_the_school_clauses_replace_the_default_with_the_enrollment_data(): void
    {
        $this->company->update(['contract_clauses' => '<h2>Regras da casa</h2><ul><li><p>{o_aluno} {aluno}, de {responsavel}, segue o regimento da {escola}.</p></li></ul><script>alert(1)</script>']);

        $this->contract()
            ->assertSee('Regras da casa')
            ->assertSee('A aluna Marina Souza, de Carla &lt;b&gt;Souza&lt;/b&gt;, segue o regimento da Colégio Teste.', false)
            ->assertDontSee('alert(1)', false)
            ->assertDontSee('Das obrigações')
            // O que é do sistema continua: partes e assinaturas
            ->assertSee('Contratantes')
            ->assertSee('Responsável legal');
    }

    public function test_the_company_screen_starts_from_the_current_text_and_saves_the_changes(): void
    {
        Livewire::test(EditCompany::class)
            ->assertSee('Contrato de matrícula')
            ->call('save')
            ->assertHasNoFormErrors();

        // Salvar a tela sem mexer no texto mantém o contrato igual, com os títulos e os negritos
        $saved = (string) $this->company->fresh()->contract_clauses;
        $this->assertStringContainsString('{condicoes_do_plano}', $saved);
        $this->assertSame(4, substr_count($saved, '<h2'));
        $this->assertSame(substr_count(ContractClauses::DEFAULT, '<strong>'), substr_count($saved, '<strong>'));
        $this->contract()->assertSee('Das obrigações')->assertSee('Do cancelamento')->assertDontSee('{plano}');
    }

    public function test_formatting_survives_saving_the_company_screen(): void
    {
        $this->company->update(['contract_clauses' => '<h3>Valores</h3><p style="text-align: center">Texto centralizado</p>'
            .'<ol><li><p>Primeiro item</p></li></ol><table><tbody><tr><td><p>{plano}</p></td></tr></tbody></table>']);

        Livewire::test(EditCompany::class)->call('save')->assertHasNoFormErrors();

        $this->contract()
            ->assertSee('<h3>Valores</h3>', false)
            ->assertSee('text-align: center', false)
            ->assertSee('<ol', false)
            ->assertSee('<table', false)
            ->assertSee('não especificado');
    }

    private function contract()
    {
        return $this->get(route('enrollments.contract', $this->enrollment))->assertOk();
    }
}

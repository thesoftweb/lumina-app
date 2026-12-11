<?php

namespace Tests\Feature;

use App\Filament\Clusters\EnrollmentsCluster;
use App\Filament\Clusters\PayablesCluster;
use App\Filament\Clusters\ReportsCluster;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Pages\CashFlowPage;
use App\Filament\Resources\AcademicYears\AcademicYearResource;
use App\Filament\Resources\AcademicYears\Pages\ListAcademicYears;
use App\Filament\Resources\Bills\Pages\ManageBills;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Enrollments\Pages\ListEnrollments;
use App\Models\Company;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_every_group_in_the_defined_order(): void
    {
        $groups = $this->navigationFor('admin');

        $this->assertSame(
            ['Sala de aula', 'Acadêmico', 'Financeiro', 'Cadastros', 'Gestão'],
            array_values(array_filter(array_keys($groups))),
        );
    }

    public function test_items_inside_groups_follow_the_defined_order(): void
    {
        $groups = $this->navigationFor('admin');

        $this->assertSame(['Alunos', 'Turmas', 'Matrículas', 'Boletins', 'Frequências', 'Agendas', 'Documentos emitidos'], $groups['Acadêmico']);
        $this->assertSame(['Faturas', 'Inadimplência', 'Contas a pagar', 'Contas e saldos', 'Eventos e contribuições'], $groups['Financeiro']);
        $this->assertSame(['Clientes', 'Professores', 'Fornecedores e funcionários'], $groups['Cadastros']);
        $this->assertSame(['Relatórios', 'Configurações'], $groups['Gestão']);
    }

    public function test_teacher_only_sees_classroom_and_academic_items(): void
    {
        $groups = $this->navigationFor('teacher');

        $this->assertSame(['Sala de aula', 'Acadêmico'], array_values(array_filter(array_keys($groups))));
        $this->assertNotContains('Matrículas', $groups['Acadêmico']);
        $this->assertNotContains('Rematrículas', $groups['Acadêmico']);
        $this->assertContains('Fazer chamada', $groups['Sala de aula']);
        $this->assertContains('Lançar notas', $groups['Sala de aula']);
        $this->assertArrayNotHasKey('Gestão', $groups);
        $this->assertArrayNotHasKey('Configurações', $groups);
    }

    public function test_secretary_sees_office_items_but_not_admin_only_ones(): void
    {
        $groups = $this->navigationFor('secretary');

        $this->assertSame(['Diário de classe', 'Planos de aula'], $groups['Sala de aula']);
        $this->assertSame(['Alunos', 'Turmas', 'Matrículas', 'Boletins', 'Frequências', 'Agendas', 'Documentos emitidos'], $groups['Acadêmico']);
        $this->assertSame(['Faturas', 'Inadimplência', 'Contas a pagar', 'Contas e saldos', 'Eventos e contribuições'], $groups['Financeiro']);
        $this->assertSame(['Clientes', 'Professores', 'Fornecedores e funcionários'], $groups['Cadastros']);
        $this->assertSame(['Relatórios', 'Configurações'], $groups['Gestão']);
    }

    public function test_clusters_group_their_screens_and_hide_what_the_profile_cannot_open(): void
    {
        $this->navigationFor('admin');

        $this->assertSame([
            'Gestão' => ['Empresa', 'Usuários'],
            'Acadêmico' => ['Ano letivo', 'Bimestres', 'Níveis', 'Disciplinas'],
            'Financeiro' => ['Planos e mensalidades', 'Plano de contas'],
            'Atendimento' => ['Base de conhecimento', 'Documentos para envio'],
        ], $this->subNavigation(ListAcademicYears::class));
        $this->assertSame(['' => ['Matrículas', 'Rematrículas']], $this->subNavigation(ListEnrollments::class));
        $this->assertSame(['' => ['Contas a pagar', 'Contas fixas']], $this->subNavigation(ManageBills::class));
        $this->assertSame([
            'Acadêmico' => ['Lista de alunos', 'Frequência'],
            'Eventos' => ['Contribuições de eventos'],
            'Financeiro' => ['Fechamento do caixa', 'Fluxo de caixa', 'Resultado do mês'],
        ], $this->subNavigation(CashFlowPage::class));

        $this->get(SettingsCluster::getUrl())->assertRedirect(CompanyResource::getUrl());
    }

    public function test_secretary_only_sees_the_settings_the_role_can_open(): void
    {
        $this->navigationFor('secretary');

        $this->assertSame([
            'Acadêmico' => ['Ano letivo', 'Bimestres', 'Níveis', 'Disciplinas'],
            'Financeiro' => ['Plano de contas'],
            'Atendimento' => ['Base de conhecimento', 'Documentos para envio'],
        ], $this->subNavigation(ListAcademicYears::class));

        $this->get(SettingsCluster::getUrl())->assertRedirect(AcademicYearResource::getUrl());
        $this->get(CompanyResource::getUrl())->assertForbidden();
    }

    public function test_teacher_cannot_open_office_clusters(): void
    {
        $this->navigationFor('teacher');

        foreach ([SettingsCluster::class, PayablesCluster::class, ReportsCluster::class, EnrollmentsCluster::class] as $cluster) {
            $this->get($cluster::getUrl())->assertForbidden();
        }
    }

    public function test_each_menu_item_has_a_distinct_icon(): void
    {
        $this->navigationFor('admin');
        $icons = collect(Filament::getNavigation())
            ->flatMap(fn ($group) => $group->getItems())
            ->map(fn ($item) => $item->getIcon() instanceof \BackedEnum ? $item->getIcon()->value : (string) $item->getIcon())
            ->filter();

        $dupes = $icons->duplicates()->values()->all();
        $this->assertSame([], $dupes, 'Ícones repetidos: '.implode(', ', $dupes));
    }

    /** @return array<string, list<string>> grupo => rótulos das abas do cluster, na ordem */
    private function subNavigation(string $page): array
    {
        $result = [];
        foreach (Livewire::test($page)->instance()->getCachedSubNavigation() as $group) {
            $result[(string) ($group->getLabel() ?? '')] = collect($group->getItems())
                ->map(fn ($item) => $item->getLabel())->values()->all();
        }

        return $result;
    }

    /** @return array<string, list<string>> grupo => rótulos dos itens, na ordem do menu */
    private function navigationFor(string $role): array
    {
        $this->seed(RolePermissionSeeder::class);
        $company = Company::create(['name' => 'Escola', 'email' => 'escola@example.test']);
        $user = User::create(['name' => ucfirst($role), 'email' => "{$role}@example.test", 'password' => 'password', 'company_id' => $company->id]);
        $user->assignRole($role);

        if ($role === 'teacher') {
            Teacher::create(['name' => 'Professor', 'email' => 'teacher@example.test', 'user_id' => $user->id]);
        }

        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $result = [];
        foreach (Filament::getNavigation() as $group) {
            $result[(string) ($group->getLabel() ?? '')] = collect($group->getItems())
                ->map(fn ($item) => $item->getLabel())->values()->all();
        }

        return $result;
    }
}

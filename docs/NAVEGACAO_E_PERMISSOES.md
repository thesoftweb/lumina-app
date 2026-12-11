# Navegação do painel e visibilidade por permissão

## Estrutura do menu

Grupos e ordem definidos em `app/Enums/NavGroup.php` (a ordem dos `case` é a ordem no menu). Ordem dos itens dentro do grupo: `$navigationSort` de cada Resource/Page.

| Grupo | Itens (em ordem) |
| --- | --- |
| (sem grupo) | Painel, Meu perfil (professor) |
| Sala de aula | Fazer chamada, Lançar notas, Diário de classe, Planos de aula, Aniversariantes |
| Acadêmico | Alunos, Turmas, **Matrículas** (cluster), Boletins, Frequências, Agendas, Documentos emitidos |
| Financeiro | Faturas, Inadimplência, **Contas a pagar** (cluster), Contas e saldos, Eventos e contribuições |
| Cadastros | Clientes, Professores, Fornecedores e funcionários |
| Gestão | **Relatórios** (cluster), **Configurações** (cluster) |

Critérios: grupos por tarefa (o professor usa "Sala de aula" todo dia; secretaria usa "Acadêmico"), itens mais usados primeiro, ícone exclusivo por item.

### Clusters (telas agrupadas num item só)

O que se abre pouco fica dentro de um cluster: um único item no menu, com as telas em abas. As classes estão em
`app/Filament/Clusters`; cada tela entra no cluster pela propriedade `$cluster`.

| Cluster | Telas (em ordem) | Abas |
| --- | --- | --- |
| Matrículas (`EnrollmentsCluster`) | Matrículas, Rematrículas | no topo |
| Contas a pagar (`PayablesCluster`) | Contas a pagar, Contas fixas. O contador de vencidas aparece no item do menu. | no topo |
| Relatórios (`ReportsCluster`) | **Acadêmico:** Lista de alunos, Frequência. **Eventos:** Contribuições de eventos. **Financeiro:** Fechamento do caixa, Fluxo de caixa, Resultado do mês. Ver `docs/RELATORIOS.md`. | lista lateral, separada pelo `$navigationGroup` de cada tela |
| Configurações (`SettingsCluster`) | **Gestão:** Empresa, Usuários. **Acadêmico:** Ano letivo, Bimestres, Níveis, Disciplinas. **Financeiro:** Planos e mensalidades, Plano de contas. **Atendimento:** Base de conhecimento, Documentos para envio. | lista lateral, separada pelo `$navigationGroup` de cada tela |

- **Permissões:** cada aba continua com a própria regra. O cluster só mostra as abas que o perfil pode abrir e
  só aparece no menu se houver ao menos uma. Quem digita o endereço de um cluster sem acesso recebe 403
  (`OpensFirstAllowedItem`).
- **Endereços:** as telas de um cluster ficam sob o endereço dele, por exemplo `/admin/configuracoes/...`,
  `/admin/pagamentos/...`, `/admin/relatorios/...` e `/admin/matriculas/...`. Use sempre `Resource::getUrl()` ou
  `Page::getUrl()`, nunca o endereço escrito à mão.
- **Tela nova num cluster:** defina `$cluster`. Nas abas do topo, não defina `$navigationGroup`; nos clusters de
  Relatórios e Configurações, use o grupo para escolher a seção da lista lateral. A ordem vem do `$navigationSort`.

Regras do Filament 4 que importam aqui:
- O grupo não pode ter ícone se os itens têm ícone (gera exceção). Por isso o enum só tem rótulo.
- Para um item novo: `$navigationGroup = NavGroup::X`, `$navigationSort`, `$navigationLabel`, `$navigationIcon` (ícone diferente dos demais; o teste `NavigationTest` falha se repetir).

## Papéis

O sistema tem três papéis, criados pelo `RolePermissionSeeder`. Quem tinha o antigo papel `coordinator` passou a `secretary` (migration `2026_10_22_000001_replace_coordinator_role_with_secretary`).

| Papel | Quem é | Em resumo |
| --- | --- | --- |
| `admin` | Direção / gestão | Acesso total. É o único que exclui registros, gerencia usuários e papéis, altera os dados da empresa (inclusive a chave do Asaas), e os planos e mensalidades (preços). |
| `secretary` | Secretaria escolar | Rotina da escola: matrículas, alunos, responsáveis, cobranças, contas a pagar e caixa, documentos e estrutura do ano letivo. Cadastra e edita, mas não exclui. Consulta o pedagógico sem alterar. |
| `teacher` | Professor | Só as próprias turmas: chamada, notas, diário de classe, planos de aula, boletins e aniversariantes. Precisa estar vinculado a um cadastro de professor para entrar no painel; o acesso é criado no cadastro do professor (veja `docs/ACESSO_DO_PROFESSOR.md`). |

| Área | `admin` | `secretary` | `teacher` |
| --- | --- | --- | --- |
| Matrículas (ficha e contrato inclusos) | total | ver, cadastrar, editar | — |
| Alunos | total | ver, cadastrar, editar | ver os das suas turmas |
| Clientes (responsáveis financeiros) | total | ver, cadastrar, editar | — |
| Faturas (cobranças dos alunos) | total | ver, gerar, editar | — |
| Contas a pagar, contas fixas, contas e saldos, plano de contas, fornecedores e funcionários | total | ver, lançar, dar baixa, editar | — |
| Relatórios (lista de alunos, frequência, contribuições de eventos, fechamento do caixa, fluxo de caixa, resultado do mês) | sim | sim | — |
| Planos e mensalidades | total | — | — |
| Turmas | total | ver, cadastrar, editar | ver as suas |
| Professores | total | ver, cadastrar, editar | o próprio cadastro |
| Ano letivo, Bimestres, Níveis, Disciplinas | total | ver, cadastrar, editar | — |
| Eventos e contribuições | total | ver, cadastrar, editar | — |
| Agendas | total | ver, cadastrar, editar | — |
| Base de conhecimento, Documentos para envio, Valores padrão do ano | total | ver, cadastrar, editar | — |
| Documentos emitidos (declarações, recibos) | emitir, reimprimir, cancelar | emitir, reimprimir | — |
| Frequência, diário de classe, planos de aula, notas | total, inclusive corrigir | só consulta | lança e edita os próprios |
| Boletins | todos | todos | das suas turmas |
| Fazer chamada, Lançar notas, Aniversariantes, Meu perfil | — | — | sim |
| Empresa, Usuários | total | — | — |
| Excluir registros | sim | não | só os próprios lançamentos |

Onde cada regra mora:
- Policies em `app/Policies`. `AdministrativePolicy` (secretaria e admin; só o admin exclui) cobre os cadastros da secretaria; `AdminOnlyPolicy` cobre usuários, empresa e planos. O mapeamento está em `AppServiceProvider::boot()`.
- Entrada no painel: `User::canAccessPanel()`.
- Páginas: `canAccess()` de cada Page (`ReportCards`, `TakeAttendance`, `Gradebook`, ...).
- O teste `RolesTest` descreve esta tabela; ao mudar um acesso, atualize os dois.

## Visibilidade por perfil e por permissão

Arquivo único: `config/navigation.php`. Chave = classe do Resource; sem entrada = qualquer usuário do painel vê (o acesso real continua nas policies).

```php
SupplierResource::class => ['roles' => ['admin'], 'permission' => null],
```

- `admin` sempre vê tudo.
- Se `permission` estiver preenchida, ela vale (Spatie Permission, `$user->can(...)`) e `roles` é ignorado.
- Para migrar um item de perfis para permissões: trocar por `['permission' => 'view_suppliers']` e criar a permissão em `RolePermissionSeeder`.
- Resources usam o trait `App\Filament\Concerns\ChecksNavigationAccess`. Pages continuam com `canAccess()`.

Importante: isto só controla o **menu**. A autorização real está nas policies (painel com `strictAuthorization`) e em `canAccess()`.

## Achados que ficaram como estavam

- **Matrículas só aparecia para `admin`:** resolvido com a criação do papel `secretary` (ver "Papéis").
- **Painel duplicado corrigido:** o menu registrava dois painéis iniciais (o do Filament e o do projeto). Ficou só o do projeto.
- **Disciplinas, Bimestres e Níveis** agora têm cadastro (Resources simples, com modal) no cluster "Configurações", visíveis para secretaria e admin. Excluir é bloqueado quando há turmas, notas ou vínculos. Estados, cidades, plano de contas e perfis de aluno continuam só por seeder.
- **Documentos e Modelos de documentos (texto livre) e contrato escolar antigo:** removidos. Os documentos da escola são emitidos em Documentos emitidos (ver `docs/DOCUMENTOS_EMITIDOS.md`); o contrato foi refeito como página de impressão da matrícula, como a ficha.

# Relatórios

Todos ficam em **Gestão › Relatórios**, numa lista lateral por área. Secretaria e admin abrem todos; o professor
não vê nenhum.

Cada relatório tem:
- **Filtros no topo**, que atualizam a tela na hora.
- **Imprimir:** abre a versão A4 em outra aba, com o cabeçalho da escola. Para PDF, use "Salvar como PDF" na
  impressão. Listas por turma saem uma turma por folha.
- **Exportar Excel:** números ficam como número (dá para somar e filtrar). Tabelas do mesmo tipo vão para uma aba
  só, com a coluna "Turma".

## O que existe

| Área | Relatório | O que mostra |
| --- | --- | --- |
| Acadêmico | **Lista de alunos** | Alunos com matrícula ativa, por turma, com as colunas escolhidas: nascimento e idade, responsável, telefones, e-mail, autorizados a buscar, endereço e uma coluna em branco para assinatura (passeio, presença em papel). No Excel, serve como lista de contatos dos responsáveis. |
| Acadêmico | **Frequência** | Presenças ÷ chamadas registradas, por aluno, no ano ou num bimestre. Por padrão só quem está abaixo de 75% (mínimo da LDB), em vermelho. Falta justificada conta como falta. |
| Eventos | **Contribuições de eventos** | Sem evento escolhido: todos os eventos do ano com adesão e valor arrecadado; com uma turma, quem contribuiu em cada evento. Com um evento: resumo por turma e a lista de cada turma, para imprimir e entregar à professora. A tela do evento tem o botão "Imprimir lista por turma". |
| Financeiro | **Fechamento do caixa** | Num dia: recebido por forma de pagamento, cada recebimento, contas pagas e o caixa físico (início do dia, entradas, saídas e quanto dinheiro deve haver no fim do dia). |
| Financeiro | **Fluxo de caixa** e **Resultado do mês** | Ver `docs/FINANCEIRO.md`. |

## Próximos (combinados, ainda não feitos)

**Gestão escolar**
- **Quadro de turmas:** alunos ativos por turma, novos e veteranos, meninos e meninas. Vagas livres precisam de um
  campo "vagas" na turma.
- **Entradas e saídas de alunos:** matrículas novas, cancelamentos e transferências por mês (ajuda no Censo
  Escolar).
- **Documentos de matrícula pendentes:** quem não entregou histórico, foto, comprovante etc.
- **Pendências dos professores:** chamadas não feitas, notas não lançadas e diário atrasado.
- **Mapa de notas da turma:** alunos × disciplinas do bimestre, com quem está abaixo da média.

**Direção** (só admin)
- **Descontos e bolsas:** quem tem, quanto, o motivo e o total que a escola deixa de receber.
- **Receita por turma e por nível:** mensalidade média e total.
- **Inadimplência por turma e mês a mês.**
- **Informe de pagamentos para o Imposto de Renda:** documento anual por responsável, em Documentos emitidos.
- **Alunos que precisam de atenção:** neurodiversidade e observações, por turma (dados sensíveis).

## Como criar um relatório novo

1. Uma classe em `app/Reports` que estende `Report`: `key()` (endereço da impressão), `defaults()` (filtros) e
   `build()`, que devolve um `ReportDocument` com destaques (`highlights`) e tabelas (`ReportTable`). Nas linhas,
   guarde o valor cru e informe o formato da coluna (`MONEY`, `PERCENT`, `NUMBER`): a tela e a impressão formatam,
   o Excel recebe o número.
2. Uma página em `app/Filament/Pages/Reports` que estende `ReportPage`: `report()`, os filtros em
   `filterComponents()`, rótulo, ícone, `$navigationGroup` (seção da lista lateral) e `$navigationSort`.
3. Registre a chave em `App\Reports\Reports` (a impressão usa a página para saber quem pode abrir).
4. Teste em `tests/Feature/ReportsTest.php`.

**Estilo das telas:** o CSS do Filament não traz as classes utilitárias do Tailwind. As telas de relatório usam as
classes `rp-*` de `public/css/reports.css`, registrado no painel. A impressão tem o próprio CSS em
`resources/views/reports/print.blade.php`.

# Pendências

Questões em aberto: decisões da escola e débitos técnicos conhecidos. Ao resolver uma, registre a
decisão e a data e mova para "Resolvidas".

## Em aberto

### 1. Multa e juros por atraso acima do praticado

**Situação atual (23/10/2026):** o Asaas está configurado com **2% de multa** e **6% ao mês de juros**.
O Lumina usa os mesmos valores para estimar o valor atualizado na tela de Inadimplência e no
resumo da fatura (Empresa › Cobrança).

**Problema:** a multa de 2% está dentro do usual, mas 6% ao mês de juros é muito acima do que
instituições de ensino praticam. Também passa do limite que a lei admite para a cobrança de
mensalidades de pessoas físicas:

- **Juros:** a cobrança entre a escola e a família é uma relação de consumo entre partes que não
  são instituição financeira. Nela vale o limite da Lei de Usura (Decreto 22.626/1933), mantido pela
  Lei 14.905/2024 para esse tipo de obrigação: **12% ao ano, ou seja, 1% ao mês**. Juros acima disso
  podem ser declarados abusivos e reduzidos na Justiça ou no Procon. Isso pode levar à devolução do
  que foi cobrado a mais (em dobro, pelo art. 42 do CDC, se houver má-fé).
- **Multa:** o padrão é **2%**, por analogia ao art. 52, §1º, do CDC. Esse é o percentual aceito
  pelos tribunais para mensalidade escolar.
- **Contrato:** o contrato de matrícula atual não tem cláusula de multa e juros. Sem previsão em
  contrato, a cobrança de encargos fica mais frágil mesmo com percentuais baixos.

**Prática em instituições de ensino:**

| Encargo | Percentual usual | Como é cobrado |
| --- | --- | --- |
| Multa | 2% | Uma vez, sobre o valor da parcela |
| Juros de mora | 1% ao mês | Proporcional por dia de atraso (cerca de 0,033% ao dia) |
| Correção monetária (opcional) | IPCA ou IGP-M | Só em atrasos longos; o Asaas não aplica sozinho |
| Desconto de pontualidade | Perdido após o vencimento | Já é o comportamento atual |

**Sugestão:** adotar **2% de multa + 1% ao mês de juros** e incluir a cláusula no contrato de
matrícula.

**Passos para resolver:**

- [ ] Validar os percentuais com o jurídico ou o contador da escola.
- [ ] Alterar os juros no painel do Asaas (Minha conta › Configurações › Juros e multa).
- [ ] Confirmar no Asaas se cobranças já emitidas mantêm os 6%. Elas podem ter ficado com a regra da
      data em que foram criadas; se for o caso, decidir se essas cobranças serão ajustadas.
- [ ] Atualizar os mesmos valores no Lumina, em Empresa › Cobrança, para as estimativas baterem.
- [ ] Incluir no contrato de matrícula a cláusula de encargos por atraso: multa, juros e perda do
      desconto de pontualidade.
- [ ] Revisar, se houver, comunicados e mensagens que citem os percentuais antigos. Isso inclui o
      modelo da mensagem de cobrança, se tiver sido personalizado.

> Este item é um levantamento técnico e não substitui a orientação jurídica da escola.

### 2. Débito técnico: acesso ao portal do aluno só com o CPF

**Situação atual (23/10/2026):** o portal (`/portal/aluno`) entra apenas com o CPF do responsável,
sem senha, sem um segundo dado e sem limite de tentativas. Quem souber o CPF de um responsável vê os
dados da família: alunos, matrículas, faturas e PIX. Com boletim e histórico no portal, também passa
a ver notas e frequência de menores.

**Risco:** exposição de dados pessoais de crianças e adolescentes (LGPD, art. 14) e tentativa de
CPFs em sequência, já que não há limite de tentativas.

**Decisão (23/10/2026):** manter como está por enquanto e tratar depois.

**Opções quando for tratar:**

- CPF + data de nascimento de um dos alunos, com limite de tentativas. É a mais simples e não exige
  cadastro.
- Código de acesso enviado por WhatsApp ou e-mail. Depende de envio automático.
- Senha do responsável criada no primeiro acesso, com recuperação por e-mail.

O mínimo imediato, independente da opção, é limitar as tentativas de acesso (`throttle` na rota
`portal.access`).

### 3. Débito técnico: celular do responsável não chega ao Asaas

**Situação atual (10/12/2026):** `AsaasService::buildCustomerPayload()` (`app/Services/AsaasService.php:578`)
monta o cadastro enviado ao Asaas na criação e na atualização do cliente (`createOrUpdateCustomer` e
`updateCustomer`). Ele manda o telefone do responsável só no campo `phone`. No Asaas, `phone` é o
telefone **fixo**. As notificações por SMS e WhatsApp do Asaas vão para o campo `mobilePhone`, que nunca
é preenchido.

**Efeito:** o Asaas só consegue mandar lembretes de vencimento e atraso por **e-mail**. Famílias sem
e-mail cadastrado não recebem nada do Asaas. Isso combina com o que a escola observa: "o Asaas notifica
quando o cadastro está atualizado".

**Correção proposta:**

- Enviar `mobilePhone` quando o número for celular: 11 dígitos com DDD e o 9 na frente, já sem
  formatação e sem o 55.
- Continuar enviando `phone` apenas quando o número for fixo (10 dígitos).
- Testar com `Http::fake` os dois casos (celular e fixo), além de número vazio e número com formatação.

**Cuidados ao corrigir:**

- **Mudança visível para as famílias:** depois da correção, o Asaas passa a mandar SMS/WhatsApp para
  quem hoje só recebe e-mail (ou não recebe nada). Avisar a secretaria antes.
- **Tarifas:** conferir na conta do Asaas se as notificações por SMS/WhatsApp têm custo e quais estão
  ligadas (Minha conta › Notificações).
- **Clientes que já existem no Asaas:** só passam a ter o celular quando forem atualizados. Rodar uma
  sincronização completa depois da correção, junto com o item 4.

**Relação:** pré-requisito da régua de cobrança pelo WhatsApp (`docs/AUTOMACAO_ATENDIMENTO_WHATSAPP.md`,
seção 15.3).

**Decisão (10/12/2026):** documentar agora e corrigir depois.

### 4. Débito técnico: agendamentos do `app/Console/Kernel.php` não rodam

**Situação atual (10/12/2026):** no Laravel 12, com o `bootstrap/app.php` atual
(`Application::configure()->withRouting(commands: routes/console.php)`), o arquivo
`app/Console/Kernel.php` **não é carregado**. Só valem os agendamentos de `routes/console.php`. Hoje lá
existe apenas o `asaas:reconcile`, diário às 03:00.

**Agendamentos que provavelmente estão parados** (definidos só no `Kernel.php`):

| Comando | Agendamento previsto | Efeito de não rodar |
| --- | --- | --- |
| `asaas:sync-customers --limit=500` | Diário, 00:30 | Cadastro corrigido no Lumina só chega ao Asaas quando sai uma cobrança nova para aquele responsável (`createCharge` chama `createOrUpdateCustomer`). Até lá, o Asaas notifica com os dados antigos |
| `asaas:generate-charges --limit=1000` | Dia 1 do mês, 08:00 | Cobranças do mês não são geradas sozinhas no Asaas. Confirmar se hoje alguém gera manualmente |
| `asaas:sync-payments --limit=500` | A cada 4 horas | Em parte coberto pelo webhook do Asaas e pelo `asaas:reconcile` diário. Avaliar se ainda é necessário |

**Primeiro passo:** rodar `php artisan schedule:list` no servidor para confirmar o que está agendado de
fato.

**Correção proposta:**

- Levar para `routes/console.php` os agendamentos que continuarem necessários, com os mesmos horários,
  `withoutOverlapping` e os logs de sucesso e falha.
- Para o `asaas:generate-charges`, antes de ligar, conferir se não vai duplicar cobranças que a
  secretaria já gera manualmente.
- Apagar o `app/Console/Kernel.php`, para ninguém mais agendar algo nele achando que roda.
- Sincronizar o responsável com o Asaas também ao salvar o cadastro (alteração de nome, e-mail, telefone
  ou endereço), em fila, para não depender do agendamento diário.
- Conferir no Forge se o cron do `schedule:run` está ativo (Scheduler).

**Relação:** pré-requisito da Fase 0 de `docs/AUTOMACAO_ATENDIMENTO_WHATSAPP.md` (item 3.1) e da régua de
cobrança (seção 15.3). Corrigir junto com o item 3.

**Decisão (10/12/2026):** documentar agora e corrigir depois.

### 5. Rematrícula feita direto em Matrículas fica solta da ficha de rematrícula

**Situação atual (10/12/2026):** já houve rematrículas de 2027 feitas direto em **Matrículas › Nova
matrícula**, sem passar pela ficha de rematrícula. O sistema aceita a matrícula (a regra de uma matrícula
por aluno e ano é respeitada e o "novato" é detectado pelo histórico), mas sobram quatro lacunas:

1. **A ficha de rematrícula continua aberta.** Isso acontece quando a ficha foi gerada antes da matrícula
   manual. Só a conversão marca a ficha como "Matriculada" (`PreEnrollmentConverter`). O formulário da
   ficha esconde essa opção, e converter de novo é recusado porque o aluno já tem matrícula no ano. A
   ficha aparece como pendente no funil e nos números do painel, e entraria no contato automático de
   rematrícula. Fichas geradas **depois** da matrícula manual não têm o problema: a geração em lote
   (`ReenrollmentCampaign`) pula quem já tem matrícula no ano novo.
2. **Sem vínculo com o ano anterior.** Só a conversão grava `previous_enrollment_id`. A matrícula direta
   não sabe qual era a matrícula de 2026.
3. **Situação diferente.** Pela ficha, a matrícula nasce "Reservada". Direto em Matrículas, a situação
   padrão é "Ativa", e uma matrícula de 2027 fica ativa enquanto 2026 ainda está em curso. A ativação das
   reservadas no início do ano ainda não existe (`docs/PRE_MATRICULA.md`, seção 6).
4. **E-mail e telefone novos não entram.** Na matrícula direta, a família não atualiza os dados pela
   ficha. Pela ficha, a conversão só preenche o e-mail do responsável quando ele está vazio.

**Conferir agora (sem mudar código):**

- [ ] Em Pré-matrículas (2027, tipo Rematrícula), procurar fichas abertas de alunos que já têm matrícula
      de 2027.
- [ ] Nas matrículas de 2027 feitas à mão, conferir a situação ("Reservada" é o recomendado) e se a taxa e
      as mensalidades geradas têm os vencimentos certos. Gerar a cobrança cria a cobrança no Asaas.
- [ ] O teste manual da rematrícula (R9 a R13 de `docs/RELATORIO_TESTES_PRE_MATRICULA.md`) ainda está
      "Pendente".

**Correção proposta:**

- Ao criar uma matrícula, fechar como "Matriculada" a ficha aberta do mesmo aluno e ano, gravando
  `enrollment_id`, `converted_at`, `converted_by` e `previous_enrollment_id`.
- Ação "Vincular a matrícula existente" na ficha, para os casos que já aconteceram.
- Na matrícula direta, preencher `previous_enrollment_id` com a matrícula do ano anterior e sugerir a
  situação "Reservada" quando o ano ainda não começou.

**Relação:** a seleção do contato automático de rematrícula também passa a excluir quem já tem matrícula
no ano novo (`docs/AUTOMACAO_ATENDIMENTO_WHATSAPP.md`, seção 5.1).

### 6. Contrato de matrícula com cláusula de suspensão por inadimplência

**Situação atual (10/12/2026):** o contrato (`resources/views/enrollments/contract.blade.php:389`) diz
"Em caso de inadimplência, a ESCOLA poderá suspender as atividades do aluno". A Lei 9.870/1999, art. 6º,
proíbe suspender provas, reter documentos escolares e aplicar qualquer outra penalidade pedagógica por
inadimplência. O desligamento só é admitido ao fim do ano letivo (art. 6º, §1º). O contrato também não
tem a cláusula de multa e juros (item 1).

**Por que agora:** a escola vai enviar o contrato de 2027 às famílias, inclusive em lote pelo kit da
matrícula (`docs/AUTOMACAO_ATENDIMENTO_WHATSAPP.md`, seção 16).

**Passos:**

- [ ] Revisar o texto do contrato com o jurídico: retirar ou reescrever a cláusula de suspensão e incluir
      multa, juros e perda do desconto de pontualidade (item 1).
- [ ] Atualizar a view do contrato antes de enviar os contratos de 2027.

> Este item é um levantamento técnico e não substitui a orientação jurídica da escola.

## Resolvidas

_Nenhuma ainda._

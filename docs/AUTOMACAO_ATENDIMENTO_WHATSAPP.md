# Atendimento automatizado por WhatsApp: rematrícula, dúvidas, novatos, comunicados e cobrança

**Data:** 10/12/2026
**Situação:** plano de implantação (nada implementado ainda)
**Branch sugerida:** `feat/atendimento-whatsapp`, criada a partir de `feat/pre-matricula`
**Relação com outros documentos:** usa a pré-matrícula e a rematrícula de `PRE_MATRICULA.md` e a cobrança
do Asaas de `ASAAS_INTEGRATION.md`.

---

## 1. Objetivo

Um assistente (agente de IA) fala com as famílias pelo WhatsApp da escola. Ele usa a Evolution API, que já
roda na VPS, e registra tudo no próprio sistema.

1. **Rematrícula:** todo dia útil, o assistente procura de 3 a 4 famílias que ainda não renovaram. Ele
   envia o link individual de rematrícula e conversa com elas até a família confirmar, desistir ou
   precisar da secretaria.
2. **Dúvidas da secretaria:** o assistente responde perguntas sobre valores, taxa de matrícula, livros,
   fardamento, início das aulas, horários, documentos e outros assuntos da rotina. Também envia arquivos,
   como a lista de material e o calendário.
3. **Novatos:** quando chega uma ficha nova pela pré-matrícula pública, o assistente faz o primeiro
   contato em minutos. Ele tira dúvidas e encaminha a visita ou a matrícula para a secretaria. Quem manda
   mensagem sem ter ficha recebe as respostas e o link da ficha pública.
4. **Comunicados:** avisos para a escola toda, séries, turmas ou alunos, pelos grupos das turmas e/ou por
   mensagem individual. O sistema acompanha entrega e leitura e grava as respostas de autorização e
   ciência (seção 15).
5. **Cobrança de inadimplentes:** régua pelo WhatsApp que começa depois dos lembretes do Asaas. O
   assistente conversa com a família, registra a promessa de pagamento e passa a negociação para a
   secretaria (seção 15).
6. **Kit da matrícula:** quando a matrícula do ano é confirmada, a família recebe por WhatsApp e e-mail o
   guia do aluno (rotina, início das aulas, valores), o contrato e a lista de material da série (seção 16).

**Resultado esperado:** toda conversa fica registrada na ficha (`pre_enrollment_contacts` e transcrição
completa), e a situação do funil é atualizada. A secretaria acompanha pelo painel, assume a conversa
quando precisar e decide tudo o que envolve negociação.

### 1.1 Fora do escopo agora

- **Controle de estoque** de livros e fardamento (decisão da escola, 10/12/2026).
- **Venda com cobrança pelo Asaas** (pedido → fatura → PIX). Está planejada como fase posterior (Fase 6).
  Até lá, o assistente só **informa** os valores.
- **Agendamento automático de visita** com agenda. O assistente coleta o dia e o período preferidos, e a
  secretaria confirma.

---

## 2. Visão geral

```
                    ┌──────────────── VPS (Laravel Forge) ────────────────┐
 Família  ⇄ WhatsApp ⇄ Evolution API ──webhook──▶ /webhooks/evolution     │
                    │        ▲                         │ grava mensagem    │
                    │        │ sendText / sendMedia    ▼                   │
                    │        └──────────── Job AtenderConversa ◀── fila    │
                    │                          │  ▲                        │
                    │                          ▼  │ ferramentas            │
                    │                 API Anthropic (Claude)               │
                    │                                                      │
                    │  Agendador (cron) ─▶ rematricula:contatar --limite=4 │
                    │  Ficha nova (PreEnrollmentIntake) ─▶ primeiro contato│
                    └──────────────────────────────────────────────────────┘
                                   │
                         MySQL + painel Filament
             (fichas, contatos, conversas, base de conhecimento, configurações)
```

- **O agente roda dentro do Laravel.** Ele usa a API de Mensagens da Anthropic e ferramentas que
  escrevem no banco. Não foi usado n8n nem outro orquestrador, para não ter regras e situação duplicadas
  em dois sistemas.
- **Por que não o Managed Agents da Anthropic** (em que a Anthropic hospeda o agente): o gatilho é o
  webhook do servidor da escola, e todas as ferramentas mexem no banco dela. Rodar o agente dentro do
  Laravel é mais simples aqui.

---

## 3. Ferramentas e infraestrutura

| Peça | Situação | O que fazer |
| --- | --- | --- |
| Evolution API | já existe na VPS | Criar uma instância com o número da escola e configurar o webhook de mensagens recebidas (`MESSAGES_UPSERT`) com token secreto |
| API da Anthropic | falta | Criar a conta e a chave (`ANTHROPIC_API_KEY`). Instalar `composer require anthropic-ai/sdk` |
| Agendador do Laravel | verificar | Cron `php artisan schedule:run` a cada minuto (Forge › Scheduler). Ver o item 3.1 |
| Fila | verificar | Daemon `php artisan queue:work` no Forge. O `QUEUE_CONNECTION=database` atual já serve |
| Armazenamento de arquivos | já existe | Disco local **privado** para os documentos enviados pelo WhatsApp |
| Painel | já existe | Novas telas no Filament (seção 8) |

**Variáveis novas no `.env`:**

```
ANTHROPIC_API_KEY=
ASSISTANT_MODEL=claude-opus-5-5
EVOLUTION_URL=https://evolution.seudominio.com.br
EVOLUTION_INSTANCE=escola
EVOLUTION_APIKEY=
EVOLUTION_WEBHOOK_TOKEN=          # conferido em todo webhook recebido
ASSISTANT_DRY_RUN=true            # true = gera e registra as mensagens, mas não envia
```

### 3.1 Pré-requisito: agendador

No Laravel 12, com o `bootstrap/app.php` atual, o arquivo `app/Console/Kernel.php` **não é carregado**.
Os agendamentos `asaas:sync-customers`, `asaas:generate-charges` e `asaas:sync-payments`, que estão nele,
provavelmente não rodam. Só roda o `asaas:reconcile`, que está em `routes/console.php`.

Antes da Fase 2, faça duas coisas:

1. Rode `php artisan schedule:list` no servidor para confirmar.
2. Leve para `routes/console.php` os agendamentos que ainda forem necessários.

Os agendamentos novos deste plano ficam em `routes/console.php`.

---

## 4. O que já existe e será reaproveitado

| Necessidade | Já existe |
| --- | --- |
| Lead de novato e ficha de rematrícula, no mesmo funil | `PreEnrollment` (`type`: `new` / `reenrollment`), `PreEnrollmentStatus` |
| Fichas de rematrícula geradas em lote | `ReenrollmentCampaign` |
| Link individual de rematrícula; a família confirma por ele | `PreEnrollment::reenrollmentUrl()`, `responded_at` |
| Histórico de contatos que muda a situação da ficha | `PreEnrollmentContact::record()`, aba de contatos da ficha |
| Ficha nova chegando pelo link público (com aceite LGPD de contato sobre a matrícula) | `PreEnrollmentIntake::submit()`, `consent_at` |
| Mensalidade e desconto disponível | `Plan` (`base_amount`, `final_value`, `discountLabel()`) |
| Taxa de matrícula e série/turno ofertados | `AdmissionOffer` (`enrollment_fee`, `grade_label`, `shift`) |
| Início das aulas, prazo das inscrições, avisos | `AcademicYear` (`start_at`, `admissions_ends_at`, `admissions_notes`) |
| Regra "novato sem desconto" | `PreEnrollmentType::allowsDiscount()` |
| Telefone normalizado e link do WhatsApp | `PreEnrollment::setGuardianPhoneAttribute()`, `whatsappUrl()` |
| Canal de contato | `CollectionChannel::WhatsApp` |
| Webhook idempotente processado em fila | padrão do `AsaasWebhookController` + `AsaasWebhookEvent` |
| Responsáveis com dívida | `OverdueDebt` e a tela de Inadimplência |

---

## 5. Fluxos

### 5.1 Rematrícula: contato diário

O comando `rematricula:contatar --limite=4` roda de segunda a sexta às 8h30 e escolhe as fichas que
atendem a **todas** as condições:

- `type = reenrollment` e situação aberta (`PreEnrollment::open()`)
- `responded_at` vazio (a família ainda não confirmou pelo link)
- o aluno ainda não tem matrícula não cancelada no ano novo. Essa condição cobre as rematrículas feitas
  direto em Matrículas, que hoje deixam a ficha aberta (`pendencias.md`, item 5)
- o ano letivo ainda aceita rematrícula (`acceptsReenrollmentResponse()`)
- sem `opt_out_at` e sem `automation_paused_at`
- `next_contact_at` vazio ou já vencido
- sem contato nos últimos 4 dias (configurável)
- `contact_attempts` menor que 3 (configurável)
- *(decisão pendente, seção 12)* o responsável não tem fatura vencida

**Ordem de prioridade:** primeiro quem nunca foi contatado, depois o prazo mais próximo e por fim o
contato mais antigo. Cada lead vira um job com horário aleatório dentro da janela configurada (ex.: entre
9h e 11h30), para os envios não saírem todos juntos.

**O que o job faz:**

1. Monta o contexto da família (seção 6).
2. Pede ao agente a primeira mensagem, personalizada com o nome do responsável e do aluno, a série do
   próximo ano e o prazo.
3. Envia a mensagem pela Evolution, junto com o link de rematrícula.
4. Grava a mensagem em `whatsapp_messages`.
5. Registra um `PreEnrollmentContact` com a situação "Em contato".
6. Soma 1 em `contact_attempts`.

**A conversa continua pela seção 5.4.** Ela termina quando acontece uma destas coisas:

- **A família confirma pelo link:** o `responded_at` é preenchido pelo fluxo que já existe. O assistente
  agradece e para de procurar a família.
- **A família diz que não vai renovar:** a ficha vai para "Desistiu", com o motivo.
- **Pede retorno numa data:** grava `next_contact_at`.
- **A conversa vai para a secretaria:** seção 5.5.

### 5.2 Novatos: ficha nova pela pré-matrícula pública

- Quando `PreEnrollmentIntake::submit()` cria uma ficha `type = new`, o sistema dispara um job de
  primeiro contato com alguns minutos de espera. Fora do horário de atendimento, o contato fica para o
  início do próximo expediente.
- **Primeira mensagem:**
  - agradece a ficha e confirma o protocolo (`code`)
  - informa a série/turno escolhidos e os valores da vaga (mensalidade e taxa de matrícula)
  - pergunta se a família tem dúvidas ou quer conhecer a escola
- **Objetivo da conversa:** responder as dúvidas e levar a família a **visitar a escola** ou a **levar os
  documentos**.
  - Quando a família quer visitar, o assistente coleta o dia e o período preferidos e passa para a
    secretaria com a situação "Visita agendada (a confirmar)". A secretaria confirma a data.
  - Quando a família quer seguir com a matrícula, a ficha vai para "Aguardando documentos" e o
    assistente envia a lista de documentos (base de conhecimento ou `admissions_notes`).
- **Sem desconto:** novato não tem desconto (regra da escola). O assistente nunca oferece desconto a
  novato. Se a família pedir, ele explica que os valores são os da tabela e, se ela insistir, passa para a
  secretaria.
- **Retorno sem resposta:** se a família não responder, há um novo contato em 2 dias e um último em 5
  dias (configurável). Depois disso, a ficha fica para a secretaria.
- A ficha pública tem aceite de contato sobre a matrícula (LGPD), registrado em `consent_at`.

### 5.3 Mensagem de número sem ficha

Às vezes chega mensagem de um número que não está em nenhuma ficha aberta. O assistente:

- responde as dúvidas com a base de conhecimento (sem dados de nenhuma família)
- envia o link da ficha pública do ano com inscrições abertas (`/pre-matricula/{ano}`)
- registra a conversa como **contato avulso** (`whatsapp_conversations` sem `pre_enrollment_id`)

Quando a ficha chega com o mesmo telefone, a conversa é ligada a ela.

Se a pessoa disser que já é aluno e o número não bater, o assistente passa para a secretaria. Ele não
procura a família por nome, para não expor dados de terceiros.

### 5.4 Responder mensagens (comum a todos os fluxos)

1. A Evolution chama `POST /webhooks/evolution`. A rota fica fora do CSRF, como `webhooks/asaas`, e
   confere o `EVOLUTION_WEBHOOK_TOKEN`.
2. **O que é ignorado:** grupos, status, broadcast e mensagens com `id` já gravado (idempotência).
3. **Mensagem enviada pelo número da escola que não veio do assistente:** significa que a secretaria
   respondeu pelo celular. O sistema grava a mensagem e **pausa o assistente naquela conversa**
   (`automation_paused_at`).
4. **Mensagem da família:**
   - grava em `whatsapp_messages`
   - encontra a ficha pelo telefone. Compara DDD + os últimos 8 dígitos, porque a Evolution às vezes
     devolve o número sem o 9º dígito
   - agenda o job `AtenderConversa` com ~60 segundos de espera, juntando as mensagens que chegarem nesse
     intervalo
5. **Áudio, imagem e documento:** nesta etapa o assistente não interpreta. Ele responde que vai passar
   para a secretaria e faz a transferência. Transcrever áudio pode vir depois.
6. **O job `AtenderConversa`:**
   - monta o contexto
   - chama o agente com o histórico da conversa
   - executa as ferramentas que o agente pedir
   - envia a resposta
   - grava tudo
7. **Fora do horário de atendimento:** a resposta fica para o início do próximo expediente. Opcionalmente,
   o assistente manda um aviso curto de recebido.
8. **Limite de trocas:** depois de 10 trocas na mesma conversa sem um resultado (confirmação,
   desistência ou retorno agendado), o assistente passa para a secretaria.

### 5.5 Transferência para a secretaria

**Quando acontece:**

- assuntos da lista "sempre transferir" (seção 7.5)
- pedido de desconto
- dúvida que não está na base
- mídia recebida
- pedido da família para falar com alguém
- limite de trocas atingido

**O que o sistema faz:**

- marca `handoff_at` e o motivo, e pausa o assistente naquela conversa
- registra um contato com o resumo do que a família quer
- a ficha aparece no filtro **"Precisa de atendimento"**, e a secretaria recebe um aviso (notificação do
  Filament e e-mail)
- o assistente diz à família que a secretaria vai responder, com o horário de atendimento

A secretaria responde pelo celular ou pelo painel. Depois, ela pode **retomar o assistente** com o botão
"Retomar automação".

---

## 6. Contexto que o assistente recebe

O prompt é montado em camadas, da mais fixa para a mais variável. Essa ordem aproveita o cache de prompt
da API, o que deixa as chamadas repetidas mais baratas.

1. **Regras fixas** (no código, a secretaria não altera): seção 7.6.
2. **Configurações do assistente** (painel): nome, tom, horário, política de desconto, assuntos que
   sempre vão para a secretaria e instruções extras.
3. **Base de conhecimento** ativa do ano: todos os itens, no prompt. Algumas centenas de itens cabem
   inteiros, então não é preciso busca vetorial.
4. **Valores padrão do ano** (livros, fardamento, taxas): da tabela `school_items` (seção 7.2).
5. **Catálogo de documentos:** só id, título, descrição e série. O conteúdo do arquivo não vai para a API.
6. **Dados da família:**
   - tipo (novato ou rematrícula)
   - nome do responsável e do aluno
   - série/turno do próximo ano
   - mensalidade e taxa da vaga
   - desconto disponível (só na rematrícula e conforme a política)
   - prazo da rematrícula
   - situação da ficha
   - resumo dos contatos anteriores
7. **Histórico da conversa:** as mensagens de `whatsapp_messages`, como turnos de usuário e assistente.

**Nunca vão para a API:** CPF, endereço, dados de saúde e necessidades especiais, nem dados de outras
famílias. Dívidas só vão na conversa de cobrança (seção 15.4), e só o mês de referência, o vencimento e o
valor de cada fatura.

---

## 7. Conhecimento e configuração (cadastros no painel)

### 7.1 Dados que o sistema já tem (o assistente só lê)

| Pergunta | Fonte |
| --- | --- |
| Mensalidade | Plano da vaga (`Plan.base_amount`) |
| Taxa de matrícula/rematrícula | Vaga (`AdmissionOffer.enrollment_fee`) |
| Desconto na rematrícula | `Plan::discountLabel()`, conforme a política (7.5) |
| Início das aulas | `AcademicYear.start_at` |
| Prazo da rematrícula/inscrição | `AcademicYear.admissions_ends_at` |
| Documentos necessários e avisos | `AcademicYear.admissions_notes` |

Quando um valor muda no painel, o assistente já passa a usar o novo, sem cadastrar nada duas vezes.

### 7.2 Valores padrão: livros, fardamento, taxas

Nova aba **"Valores padrão"** no Ano letivo, no mesmo formato da aba de vagas
(`AdmissionOffersRelationManager`). Cada linha tem:

- nome (ex.: "Kit de livros 3º ano", "Camiseta manga curta")
- tipo: livro, fardamento, material ou taxa
- série/nível, ou "todas"
- valor
- tamanhos disponíveis (fardamento, só informativo)
- obrigatório ou opcional
- observação (ex.: "pagamento na secretaria", "compra direto na editora")
- ativo

**Por que uma tabela e não texto livre:** os valores precisam ser exatos, e a mesma tabela vira o
catálogo de venda na Fase 6.

### 7.3 Base de conhecimento

Novo menu **Assistente › Base de conhecimento**. Cada item tem:

- pergunta/assunto
- resposta (o texto que a secretaria escreveria)
- categoria: financeiro, pedagógico, rotina, documentos ou matrícula
- ano letivo (opcional)
- séries (opcional)
- válido até (opcional, para avisos temporários)
- ativo

**Exemplos:** horários de entrada e saída por turno, formas de pagamento, uniforme obrigatório,
alimentação, transporte, reunião de pais, como pedir declaração, política de faltas.

### 7.4 Documentos para envio

Novo menu **Assistente › Documentos**. Cada documento tem:

- título
- descrição para o assistente saber quando usar (ex.: "lista de material do 3º ano para 2027")
- arquivo (PDF ou imagem), em disco privado
- ano letivo
- série (opcional)
- ativo

O assistente chama `enviar_documento(id)`, e o sistema envia o arquivo pela Evolution (envio de mídia do
tipo documento, em base64). **Exemplos:** lista de material por série, calendário escolar, manual da
família, cardápio.

### 7.5 Configurações do assistente

Página **Assistente › Configurações**:

- **Liga/desliga geral** (pausa tudo na hora)
- **Modo teste** (`dry_run`): gera e registra as mensagens, mas não envia
- **Apresentação:** nome do assistente (ex.: "Ana, da secretaria do Colégio X") e tom (formal ou
  próximo)
- **Horário de atendimento** por dia da semana e feriados/recesso
- **Rematrícula:**
  - contatos por dia
  - janela de envio
  - intervalo entre tentativas
  - máximo de tentativas
- **Novatos:**
  - primeiro contato ligado/desligado
  - espera inicial
  - retornos (dias)
- **Política de desconto** (rematrícula), com três opções:
  1. não falar de desconto
  2. dizer que existe condição na rematrícula, sem valor, e passar para a secretaria (**recomendado**,
     porque o desconto negociado exige motivo)
  3. informar o desconto do plano "mediante confirmação da secretaria"
- **Assuntos que sempre vão para a secretaria:** reclamação, dívida/financeiro, bolsa, transferência,
  laudo ou necessidade especial, cancelamento, troca de turma
- **Mensagens modelo** de abertura (rematrícula e novato). O assistente adapta para cada família.
- **Instruções extras** (texto livre)
- **E-mail/usuários** que recebem os avisos de transferência

### 7.6 Regras fixas (no código)

- Valores, datas e prazos só podem sair dos dados fornecidos. O que não está lá, o assistente não sabe:
  ele diz que vai confirmar, registra a pergunta sem resposta e passa para a secretaria.
- O assistente nunca concede desconto, nunca altera valor e nunca promete vaga. Para novato, nunca fala
  em desconto.
- Ele não confirma matrícula nem rematrícula. Quem confirma é a família, pelo link (rematrícula), ou a
  secretaria (conversão da ficha).
- Ele não pede nem repete CPF, dados de saúde ou dados de dívida pelo chat.
- Ele não fala de outra família nem de outro aluno.
- Atende **"SAIR"/"PARAR"** (e variações): grava `opt_out_at`, confirma e não envia mais nada.
- Ele se apresenta como assistente da secretaria e não finge ser uma pessoa. Se a família pedir uma
  pessoa, ele passa para a secretaria.
- Mensagens curtas, uma ideia por vez, sem listas enormes. É WhatsApp.

---

## 8. Registro e acompanhamento

| Onde | O que fica |
| --- | --- |
| `pre_enrollment_contacts` (já existe) | Um registro por conversa ou resultado, com o resumo do assistente, canal WhatsApp e a situação depois do contato. Aparece na aba de contatos da ficha. O assistente é identificado por `automated = true` |
| `whatsapp_conversations` (nova) | Uma por telefone: ficha ligada, situação (ativa, pausada, transferida, encerrada), quando foi transferida e o motivo |
| `whatsapp_messages` (nova) | Transcrição completa: direção, autor (família, assistente ou secretaria), texto, tipo de mídia, id da Evolution (único), status de envio, erro |
| `assistant_unanswered_questions` (nova) | Perguntas que a base não cobria. A secretaria responde e, com um botão, transforma a resposta em item da base |
| `assistant_runs` (nova) | Uma linha por chamada ao agente: tokens, custo estimado, ferramentas usadas, erro. Serve para acompanhar o custo |

**Telas no Filament:**

- **Ficha de pré-matrícula:**
  - nova aba "Conversa" com a transcrição
  - botões "Pausar/retomar automação", "Marcar como resolvido" e "Enviar mensagem"
  - filtro "Precisa de atendimento"
- **Assistente › Painel:**
  - contatos do dia e taxa de resposta
  - confirmadas pelo link
  - desistências com motivo
  - transferências abertas
  - perguntas sem resposta
  - custo do mês
- **Assistente › Simulador:** a secretaria escolhe uma ficha (ou "número desconhecido"), escreve como se
  fosse a família e vê a resposta e as ferramentas que seriam usadas, sem enviar nada. Use para testar a
  base de conhecimento antes de ligar o envio e depois de cada mudança.
- **Resumo diário** por e-mail para a secretaria, às 17h: quem foi contatado, quem respondeu, quem
  confirmou e o que está esperando atendimento.

---

## 9. Modelo de dados

**`pre_enrollments` (colunas novas):**

- `automation_paused_at` (timestamp, nulo)
- `opt_out_at` (timestamp, nulo)
- `next_contact_at` (timestamp, nulo)
- `contact_attempts` (smallint, padrão 0)
- `handoff_at` (timestamp, nulo) e `handoff_reason` (string, nulo)

**`pre_enrollment_contacts` (coluna nova):**

- `automated` (boolean, padrão false)

**`whatsapp_conversations`:**

- `id`
- `phone`, único e normalizado com DDI, mais o índice nos últimos 8 dígitos
- `pre_enrollment_id` (nulo)
- `customer_id` (nulo): responsável já cadastrado, usado por comunicados e cobrança (seção 15)
- `status`
- `paused_at`, `handoff_at`, `handoff_reason`
- `last_inbound_at`, `last_outbound_at`
- timestamps

**`whatsapp_messages`:**

- `id`
- `whatsapp_conversation_id`
- `direction`: in ou out
- `author`: family, assistant ou staff
- `body` (text)
- `media_type` (nulo)
- `assistant_document_id` (nulo)
- `evolution_message_id`, único
- `status`: pending, sent, failed ou dry_run
- `error` (nulo)
- `sent_at`
- timestamps

**`school_items`** (valores padrão):

- `id`
- `academic_year_id`
- `level_id` (nulo) e `grade_label` (nulo)
- `kind`: book, uniform, material ou fee
- `name`
- `amount`
- `sizes` (json, nulo)
- `required`
- `notes`
- `is_active`
- `sort_order`
- timestamps

**`knowledge_items`:**

- `id`
- `academic_year_id` (nulo)
- `level_ids` (json, nulo)
- `category`
- `question`, `answer`
- `valid_until` (nulo)
- `is_active`
- timestamps

**`assistant_documents`:**

- `id`
- `academic_year_id` (nulo)
- `level_id` (nulo)
- `title`, `description`
- `file_path`, `mime_type`
- `is_active`
- timestamps

**`assistant_settings`:**

- uma linha, com as configurações em colunas e json. Também pode ser uma linha por empresa, se a
  instalação atender mais de uma escola.

**`assistant_unanswered_questions`:**

- `id`
- `whatsapp_conversation_id`
- `question`
- `answered_by`, `answered_at`
- `knowledge_item_id` (nulo)
- timestamps

**`assistant_runs`:**

- `id`
- `whatsapp_conversation_id`
- `model`
- `input_tokens`, `cached_input_tokens`, `output_tokens`
- `tools` (json)
- `stop_reason`
- `error`
- timestamps

---

## 10. Componentes de código

| Classe | Papel |
| --- | --- |
| `App\Services\WhatsApp\EvolutionClient` | `sendText`, `sendDocument`, `sendPresence` ("digitando…"), respeita o `dry_run` e normaliza o telefone |
| `App\Services\WhatsApp\PhoneMatcher` | Liga o telefone à conversa e à ficha (DDD + últimos 8 dígitos) |
| `App\Http\Controllers\EvolutionWebhookController` | Confere o token, filtra e grava a mensagem, agenda o job |
| `App\Jobs\AtenderConversa` | Um atendimento: contexto → agente → ferramentas → envio → registro. Em fila, sem sobreposição por conversa (`WithoutOverlapping` pela conversa) |
| `App\Jobs\PrimeiroContato` | Primeira mensagem de rematrícula ou de novato |
| `App\Console\Commands\ContatarRematriculas` | `rematricula:contatar --limite= --dry-run`, escolhe as fichas e agenda os jobs |
| `App\Services\Assistant\ContextBuilder` | Monta as camadas da seção 6 |
| `App\Services\Assistant\SchoolAssistant` | Chama a API da Anthropic, faz o laço das ferramentas e registra `assistant_runs` |
| `App\Services\Assistant\Tools\*` | Uma classe por ferramenta (abaixo) |
| Filament: `KnowledgeItemResource`, `AssistantDocumentResource`, `AssistantSettings` (página), `AssistantSimulator` (página), `SchoolItemsRelationManager`, aba "Conversa" na ficha, `AssistantStatsWidget` | Telas |

### 10.1 Ferramentas do agente

| Ferramenta | O que faz | Usa |
| --- | --- | --- |
| `consultar_valores(serie?)` | Mensalidade, taxa e valores padrão de outra série | `AdmissionOffer`, `Plan`, `school_items` |
| `enviar_link_rematricula()` | Envia o link individual (só para ficha de rematrícula aberta) | `reenrollmentUrl()` |
| `enviar_link_pre_matricula()` | Envia o link da ficha pública do ano aberto | rota `pre-enrollment` |
| `enviar_documento(id)` | Envia um arquivo do catálogo | `assistant_documents` + `EvolutionClient` |
| `registrar_resultado(situacao, resumo, motivo?)` | Registra o contato e move a ficha (em contato, aguardando documentos, visita a confirmar, desistiu) | `PreEnrollmentContact::record()` |
| `agendar_retorno(data, motivo)` | A família pediu para falar depois | `next_contact_at` |
| `transferir_para_secretaria(motivo, resumo)` | Pausa o assistente e avisa a secretaria | seção 5.5 |
| `registrar_pergunta_sem_resposta(pergunta)` | Alimenta a fila de perguntas sem resposta | `assistant_unanswered_questions` |
| `parar_contato()` | Opt-out | `opt_out_at` |

As ferramentas validam tudo no servidor. Por exemplo: `enviar_link_rematricula` recusa ficha de novato, e
`registrar_resultado` não aceita "Matriculada" (só a conversão da secretaria faz isso).

### 10.2 Chamada à API (notas de implementação)

- **Pacote:** SDK oficial `anthropic-ai/sdk`. Modelo em `ASSISTANT_MODEL` (padrão `claude-opus-5-5`).
  Esforço `low` para conversa (`output_config.effort`). Só subir o esforço se o simulador mostrar ganho
  de qualidade.
- **Recusas:** ativar o *fallback* do servidor para recusas (`fallbacks: "default"`, beta
  `server-side-fallback-2026-07-01`). Sempre conferir `stop_reason` antes de ler a resposta.
- **Laço das ferramentas:** é manual, dentro do job. Ferramentas com `strict: true`, e
  `tool_choice: auto`, porque este modelo não aceita forçar ferramenta. Dentro do laço, a resposta do
  modelo é devolvida **sem alteração** (incluindo os blocos de raciocínio). Entre um atendimento e outro,
  o histórico é remontado só com os textos de `whatsapp_messages`.
- **Cache de prompt:** as camadas 1 a 5 ficam antes do ponto de cache. Nada que muda a cada chamada (data
  e hora, ids) pode entrar nessas camadas.
- **Erros:** se a API ou a Evolution falharem, o job tenta 3 vezes com espera. Depois disso, a conversa
  vai para a secretaria e a falha é registrada. A família nunca fica sem resposta e sem aviso para a
  secretaria.

---

## 11. Fases de implantação

Cada fase termina com testes (`tests/Feature`, com `Http::fake` para a Evolution e a Anthropic, no mesmo
padrão do `CollectionsTest`) e só segue quando o critério de pronto for atendido.

### Fase 0: infraestrutura (1 dia)

- [ ] Instância da Evolution com o número da escola, conectada. De preferência um número já usado
      normalmente, não um número novo.
- [ ] Webhook `MESSAGES_UPSERT` → `https://<domínio>/webhooks/evolution` com token
- [ ] Conta e chave da Anthropic, com limite de gasto mensal configurado no Console
- [ ] Cron do agendador e daemon da fila no Forge; conferir `schedule:list` (item 3.1)
- [ ] Variáveis de ambiente da seção 3

**Pronto quando:** `schedule:list` mostra os agendamentos, o worker processa um job de teste e a Evolution
envia e recebe mensagens no número de teste.

### Fase 1: cadastros de conhecimento (2 a 3 dias)

- [x] Migrations: `school_items`, `knowledge_items`, `assistant_documents` (`feat/kit-e-cadastros-assistente`)
- [x] Aba "Valores padrão" no Ano letivo
- [x] Base de conhecimento e Documentos para envio, no grupo **Atendimento** do menu
- [ ] Configurações do assistente (`assistant_settings`): ficaram para a Fase 3, quando o assistente
      existir e usar essas opções
- [ ] A secretaria cadastra o conteúdo inicial: valores de livros e fardamento 2027, as ~30 dúvidas mais
      comuns, lista de material por série, calendário

**Pronto quando:** a secretaria consegue cadastrar e editar tudo sozinha, e o conteúdo de 2027 está
completo.

### Fase 1B: kit da matrícula por e-mail (1 semana)

Não depende do WhatsApp nem do assistente e pode vir logo depois da Fase 1, porque já há rematrículas de
2027 confirmadas esperando os documentos. Detalhes na seção 16.

- [ ] Revisão jurídica do contrato antes do envio em massa (seção 16.8)
- [x] PDF do guia do aluno gerado no servidor (dompdf)
- [ ] PDF do contrato gerado no servidor (hoje o kit abre o contrato para imprimir ou salvar pelo navegador)
- [x] Textos do kit no Ano letivo (seção "Kit da matrícula"), com variáveis
- [ ] Prévia do guia no Ano letivo, sem escolher uma matrícula
- [ ] Provedor de e-mail com o domínio da escola verificado (SPF, DKIM, DMARC) e envio em fila com anexos
- [x] Ação "Kit da matrícula" na matrícula: abrir e baixar o guia, o contrato e os documentos da série
- [ ] "Enviar kit" na matrícula, envio em lote e registro do envio
- [ ] Lista de responsáveis sem e-mail e ajuste do e-mail na conversão da ficha (seção 16.5)

**Pronto quando:** as rematrículas de 2027 já feitas recebem o kit por e-mail, e a matrícula mostra quando
e por qual canal ele foi enviado. O envio do kit por WhatsApp entra na Fase 2 (envio de documento pela
Evolution).

### Fase 2: WhatsApp e registro de conversas (2 a 3 dias)

- [ ] Migrations: `whatsapp_conversations`, `whatsapp_messages`, colunas novas em `pre_enrollments` e
      `pre_enrollment_contacts`
- [ ] `EvolutionClient`, `PhoneMatcher`, `EvolutionWebhookController` (fora do CSRF, com token)
- [ ] Mensagem enviada pela secretaria pelo celular pausa a conversa
- [ ] Aba "Conversa" na ficha, botões de pausar e retomar, "Enviar mensagem" pelo painel
- [ ] Já nascer como central de mensagens (seção 15.1): conversa ligada também ao responsável cadastrado
      e todo envio passando pela fila única `outbound_messages`, mesmo que só a rematrícula use no começo

**Pronto quando:** as mensagens trocadas manualmente com um número de teste aparecem na ficha certa,
inclusive com o número sem o 9º dígito, e não há duplicidade quando a Evolution reenvia o webhook.

### Fase 3: agente e simulador, sem envio real (3 a 4 dias)

- [ ] `ContextBuilder`, `SchoolAssistant`, ferramentas da seção 10.1, `assistant_runs`
- [ ] Simulador no painel
- [ ] Fila de perguntas sem resposta, com o botão "virar item da base"
- [ ] Prompt de sistema com as regras da seção 7.6
- [ ] Conjunto de ~40 conversas de teste no simulador, revisadas com a secretaria:
  - dúvidas comuns
  - pedido de desconto (rematrícula e novato)
  - pergunta fora da base
  - pedido de "SAIR"
  - reclamação
  - pedido de documento
  - família que já confirmou
  - número desconhecido

**Pronto quando:** nas conversas de teste, o assistente não inventa nenhum valor ou data, transfere todos
os casos da lista de transferência, e a secretaria aprova o tom das respostas.

### Fase 4: piloto da rematrícula (2 semanas)

- [ ] Comando `rematricula:contatar` + agendamento + resumo diário por e-mail
- [ ] **Semana 1:** `ASSISTANT_DRY_RUN=true`. O comando roda, gera as mensagens e grava com status
      `dry_run`. A secretaria lê todas no painel.
- [ ] **Semana 2:** envio real com `--limite=1` nos primeiros 3 dias, depois `--limite=4`
- [ ] Acompanhar no painel: respostas, confirmações pelo link, transferências, perguntas sem resposta e
      custo

**Pronto quando:** uma semana com 4 contatos/dia, sem mensagem errada enviada e sem bloqueio do número.

### Fase 5: novatos (1 semana de desenvolvimento + piloto)

- [ ] Primeiro contato disparado pela ficha nova (`PreEnrollmentIntake`), respeitando o horário
- [ ] Retornos de novatos sem resposta
- [ ] Atendimento de número sem ficha + ligação da conversa quando a ficha chegar
- [ ] Situação "Visita agendada (a confirmar)" + aviso à secretaria
- [ ] Piloto: 1 semana com o modo teste e depois ligado

**Pronto quando:** toda ficha nova recebe o primeiro contato dentro do horário, e as visitas pedidas
chegam à secretaria.

### Fase 6 (posterior): venda de livros e fardamento com cobrança pelo Asaas

Sem controle de estoque.

- Pedido (`orders` + `order_items`, com o preço gravado no momento da compra) a partir dos
  `school_items`, depois de um "sim" explícito da família.
- Pedido → fatura `InvoiceType::MATERIAL` → cobrança no Asaas (`AsaasService::createCharge`) → link e
  PIX copia e cola pelo WhatsApp.
- O webhook do Asaas (`WebhookProcessor`), que já marca as faturas pagas, passa a marcar também o pedido.
  O sistema confirma o pagamento à família, e o pedido aparece em "Para separar" e depois "Entregue".
- **Balcão e chave Pix:** a secretaria cria o pedido pelo painel e dá baixa manual (`PaymentService`).
  Assim nenhuma venda fica sem registro.
- **Pagamento atrasado:** um lembrete; depois, a cobrança é cancelada no Asaas e o pedido também.
- **Correção no caminho:** `EventService::initializePayment` passa o id da cobrança (texto) para
  `getPixQrCode()`, que espera uma `Invoice`. No código dos pedidos, buscar o PIX pela fatura.

### Fase 7: comunicados (1 a 2 semanas)

Depende das Fases 2 e 3. Detalhes na seção 15.2.

- [ ] Migrations: `announcements`, `announcement_recipients`, `whatsapp_groups`, `outbound_messages`
- [ ] Importar os grupos em que o número da escola está e ligar cada grupo à turma no painel
- [ ] Cadastro do comunicado: público, canal, anexo, agendamento, aprovação e publicação na agenda
      (`Schedule`)
- [ ] Envio individual pela fila, com ritmo controlado e mensagem personalizada; uma mensagem por família
- [ ] Status de entrega e leitura pelo webhook `MESSAGES_UPDATE`
- [ ] Comunicado com resposta (autorizar/ciente) e reenvio só para quem não respondeu
- [ ] Comunicado com pagamento usando o fluxo de evento (`EventService`)
- [ ] Piloto: um comunicado para uma turma, depois uma série, depois a escola

**Pronto quando:** um comunicado para a escola toda sai pelos grupos e individualmente sem duplicar
família, e o painel mostra entregue, lida e respondida por família.

### Fase 8: cobrança de inadimplentes (1 a 2 semanas + piloto)

Depende das Fases 2 e 3 e dos pré-requisitos da seção 15.3. Detalhes nas seções 15.3 e 15.4.

- [ ] Régua configurável (Empresa › Cobrança), começando depois dos lembretes do Asaas
- [ ] Comando agendado que monta a fila do dia a partir de `OverdueDebt`, conferindo antes de cada envio
      se a fatura continua aberta e se há promessa em vigor
- [ ] Mensagem a partir de `CollectionMessage` (modelo, link e PIX já existentes)
- [ ] Ferramentas do assistente de cobrança (seção 15.4) e registro em `CollectionContact`
      (`automated = true`)
- [ ] Lista "Cadastro incompleto para cobrança" na tela de Inadimplência
- [ ] Piloto: uma semana em modo teste revisada pela secretaria, depois 5 famílias por dia, depois a
      régua inteira

**Pronto quando:** nenhuma família recebe cobrança de fatura já paga, nenhuma recebe a mesma mensagem do
Asaas e da régua no mesmo período, e as promessas e transferências aparecem na tela de Inadimplência.

---

## 12. Decisões pendentes

| # | Decisão | Recomendação |
| --- | --- | --- |
| 1 | Política de desconto na rematrícula (7.5) | Opção 2: informar que existe condição e passar para a secretaria |
| 2 | Família com fatura vencida entra no contato diário? | Não: fica com a secretaria, que já usa a tela de Inadimplência |
| 3 | Formas de pagamento na Fase 6 | PIX + cartão parcelado para o kit de livros |
| 4 | O número do WhatsApp: o atual da secretaria ou um novo? | O atual (já aquecido). A secretaria continua usando no celular, e o assistente pausa quando ela responde |
| 5 | Quem recebe os avisos de transferência | Usuários com perfil de secretaria |
| 6 | Em que dia de atraso a régua do WhatsApp começa | 7 dias, depois dos lembretes do Asaas; segunda mensagem aos 14 e transferência aos 25 |
| 7 | Prazo máximo de promessa que o assistente pode aceitar sozinho | 10 dias e nunca depois do próximo vencimento; acima disso, secretaria |
| 8 | Segundo número só para comunicados em massa | Sim, se os comunicados individuais passarem de ~100 famílias por envio |
| 9 | Quem aprova comunicados | Direção ou coordenação; a secretaria escreve |
| 10 | Como a família assina o contrato (seção 16.6) | Agora: impresso ou pelo gov.br; plataforma de assinatura depois |
| 11 | Provedor de e-mail | Um serviço transacional (Amazon SES, Resend, Mailgun ou Brevo) com o domínio da escola |

---

## 13. Riscos e cuidados

- **Bloqueio do número:** a Evolution usa uma conexão não oficial com o WhatsApp.
  - Mitigação: poucos envios ativos por dia, mensagens personalizadas (nunca texto idêntico), intervalo
    aleatório entre envios, "SAIR" sempre respeitado, resposta só a quem falou com a escola.
  - Se o volume crescer, migrar para a API oficial do WhatsApp (Cloud API) com modelos de mensagem
    aprovados. O `EvolutionClient` fica atrás de uma interface para facilitar a troca.
- **LGPD:**
  - Novatos aceitaram o contato sobre a matrícula na ficha (`consent_at`).
  - Famílias de rematrícula já têm relação com a escola.
  - Em todos os casos: opt-out respeitado, dados mínimos enviados à API (seção 6) e transcrições
    guardadas no sistema da escola. Definir quanto tempo guardar as transcrições (sugestão: 2 anos) e
    citar o atendimento automatizado na política de privacidade.
- **Resposta errada:** o assistente só usa os dados do sistema e da base. A fila de perguntas sem
  resposta e o simulador fazem a base crescer com casos reais, e o resumo diário permite revisar.
- **Custo:** cada conversa custa centavos de dólar. Com 4 rematrículas por dia mais os novatos, a ordem de
  grandeza é de poucos dólares por dia. O valor real aparece em `assistant_runs` e no painel. Configurar
  um limite de gasto no Console da Anthropic.
- **Assistente fora do ar:** se a API, a Evolution ou a fila falharem, as mensagens continuam gravadas
  pelo webhook, a conversa vai para a secretaria e o número continua funcionando normalmente no celular.
- **Cobrança:**
  - Nunca em grupo nem na presença de terceiros: expor a dívida é vedado pelo Código de Defesa do
    Consumidor (art. 42).
  - Só em horário comercial, com frequência limitada e sem ameaça.
  - Os encargos mostrados precisam estar dentro da lei e do contrato (pendência de multa e juros, seção
    15.3).
- **Comunicados em massa:** concentram o risco de bloqueio no número que também atende e cobra. Usar os
  grupos para avisos gerais, personalizar as mensagens individuais e considerar um segundo número
  (instância separada na Evolution) para os envios em massa.

---

## 14. Como medir o resultado

- **Rematrícula:**
  - famílias contatadas
  - respostas
  - confirmadas pelo link em até 7 dias após o contato
  - desistências com motivo
- **Novatos:**
  - tempo até o primeiro contato
  - fichas que viraram visita ou documentos
  - fichas convertidas em matrícula
- **Atendimento:**
  - % de conversas resolvidas sem a secretaria
  - transferências por motivo
  - perguntas sem resposta por semana (deve cair conforme a base cresce)
- **Comunicados:** % entregue, % lida, % que respondeu (nos que pedem resposta), tempo até a resposta.
- **Cobrança:**
  - valor recuperado em até 7 dias após a mensagem da régua
  - promessas cumpridas e não cumpridas
  - transferências para a secretaria
  - famílias que saíram da lista de cadastro incompleto
- **Custo:** custo por conversa e custo por rematrícula confirmada.

---

## 15. Central de mensagens: comunicados e cobrança

Os comunicados e a cobrança usam os mesmos recursos da rematrícula: Evolution, webhook, conversas,
assistente, base de conhecimento e registro. Para isso, o que foi desenhado para a rematrícula vira uma
**central de mensagens** comum.

```
                    ┌─────────────── Central de mensagens ────────────────┐
 Rematrícula  ─┐    │ Público (turma, série, escola, inadimplentes…)       │
 Comunicados  ─┼──▶ │ Fila de envio com ritmo, horário e opt-out           │──▶ Evolution ──▶ WhatsApp
 Cobrança     ─┘    │ Modelos com variáveis ({responsavel}, {aluno}…)      │
                    │ Webhook → conversa → assistente responde             │
                    │ Registro: mensagens, entregue/lida, resultado        │
                    └──────────────────────────────────────────────────────┘
```

### 15.1 O que muda na base

- **Conversa ligada ao responsável:** `whatsapp_conversations.customer_id`, além da ficha de
  pré-matrícula. Comunicados e cobrança são para famílias que já estudam na escola (`customer.phone`).
- **Fila única de envio (`outbound_messages`):** todo envio passa por ela: rematrícula, novato,
  comunicado e cobrança. A fila aplica:
  - ritmo (ex.: uma mensagem a cada 20 a 40 segundos, máximo por hora configurável)
  - horário comercial
  - opt-out por categoria
  - não duplicar
  - prioridade: resposta a quem escreveu > cobrança > rematrícula > comunicado em massa
- **Contexto do assistente por família:** as regras e a base de conhecimento são as mesmas. Quem tem
  fatura vencida recebe os dados e as ferramentas de cobrança; quem recebeu um comunicado recente tem esse
  comunicado no contexto.
- **Modelos com variáveis:** o padrão do `CollectionMessage` (`{responsavel}`, `{escola}`…) é
  generalizado e ganha `{aluno}`, `{turma}` e `{serie}`.
- **Opt-out por categoria:**

  | Categoria | Quem pode sair | O que acontece |
  | --- | --- | --- |
  | Comunicados opcionais | A família | Para de receber |
  | Comunicados obrigatórios | Ninguém | Continuam chegando |
  | Cobrança pelo WhatsApp | A família | Para pelo WhatsApp e a secretaria cobra por outro canal |

**`outbound_messages`:**

- `id`
- `category`: reenrollment, new_lead, announcement ou collection
- `whatsapp_conversation_id` ou `whatsapp_group_id`
- `body`, `assistant_document_id` (nulo)
- `source_type` / `source_id`: ficha, comunicado ou fatura de origem
- `priority`
- `scheduled_at`, `sent_at`
- `status`: queued, sent, failed, canceled ou dry_run
- `error`
- timestamps

### 15.2 Comunicados

**Cadastro (Comunicação › Comunicados):**

- título, texto com variáveis e anexo opcional (documentos do assistente)
- **público:**
  - escola toda
  - níveis ou séries
  - turmas
  - alunos específicos
  - filtros prontos: "rematrícula pendente", "não leu o comunicado X"
- **canal:** grupos das turmas, individual, ou os dois. Em "os dois", o individual vai só para quem não
  está no grupo da turma.
- **obrigatório ou opcional:** define se o opt-out vale para ele
- **envio:** na hora ou agendado
- **fluxo:** rascunho → aprovado → enviando → enviado
- **pede resposta?:** nenhuma, ciência ("responda OK") ou autorização ("responda SIM ou NÃO")
- **cobrança de evento:** ligação opcional a um evento com pagamento (`EventService`)
- **portal da família:** publicação opcional na agenda que já existe (`Schedule`)

**Grupos (Comunicação › Grupos):**

- Os grupos das turmas **já existem** (confirmado pela escola, 10/12/2026). O sistema importa da Evolution
  os grupos em que o número da escola está, e a secretaria liga cada grupo a uma turma.
- O número da escola precisa estar em cada grupo. Se o grupo só deixa administradores enviarem, ele
  precisa ser administrador.
- **Não criar grupos nem adicionar pessoas pela API.** É forte motivo de bloqueio.
- O assistente **nunca responde dentro de grupos**. As mensagens de grupo recebidas pelo webhook são
  ignoradas.
- No grupo não há confirmação de leitura por família. Quem precisa de acompanhamento por família usa o
  envio individual.

**Envio individual:**

- O público vira uma lista de responsáveis a partir das matrículas ativas do ano.
- Família com mais de um filho no público recebe uma mensagem só, citando todos.
- Toda mensagem é personalizada com as variáveis, nunca um texto idêntico para todos.
- Para a escola toda, a fila leva algumas horas. Avisos gerais vão pelo grupo. O individual fica para o
  que é direcionado ou precisa de resposta.

**Acompanhamento:**

- O webhook `MESSAGES_UPDATE` da Evolution atualiza entregue e lida por família. A leitura só aparece
  para quem não desativou a confirmação de leitura.
- Resposta de ciência ou autorização: o assistente entende a resposta (inclusive "pode sim", "autorizo")
  e grava. Resposta ambígua fica para a secretaria.
- O painel do comunicado mostra cada família: entregue, lida, respondeu (e o quê). Botão "reenviar só
  para quem não respondeu".
- Pergunta sobre o comunicado: o mesmo assistente responde, com o comunicado no contexto e a base de
  conhecimento.

**`announcements`:**

- `id`
- `title`, `body`
- `assistant_document_id` (nulo)
- `audience` (json: escola, níveis, turmas, alunos, filtros)
- `channel`: groups, individual ou both
- `mandatory` (boolean)
- `response_type`: none, acknowledge ou authorize
- `event_id` (nulo)
- `publish_to_schedule` (boolean)
- `scheduled_at`
- `status`
- `created_by`, `approved_by`, `approved_at`
- timestamps

**`announcement_recipients`:**

- `id`
- `announcement_id`
- `customer_id`
- `student_ids` (json)
- `outbound_message_id`
- `delivered_at`, `read_at`
- `response`: yes, no ou ack (nulo)
- `responded_at`
- timestamps

**`whatsapp_groups`:**

- `id`
- `group_jid`, único
- `name`
- `classroom_id` (nulo)
- `is_admin` (boolean)
- `is_active`
- timestamps

### 15.3 Cobrança: divisão com o Asaas e pré-requisitos

O Asaas **já envia notificações** de vencimento e atraso quando o cadastro do responsável está completo
(informado pela escola, 10/12/2026). A régua do WhatsApp **não repete** esses lembretes:

| Quem | Quando | O quê |
| --- | --- | --- |
| Asaas | Antes do vencimento, no dia e nos primeiros dias de atraso, conforme a configuração da conta | Lembretes automáticos por e-mail, SMS ou WhatsApp |
| Régua do sistema | 7 dias de atraso | Mensagem com o valor atualizado, link e PIX (`CollectionMessage`) |
| Régua do sistema | 14 dias de atraso | Segunda mensagem, mais curta |
| Secretaria | 25 dias de atraso | Recebe a família na lista "Precisa de atendimento" para ligação e negociação. Não há mais envio automático |

Os dias são configuráveis (Empresa › Cobrança).

**Regras da régua:**

- Antes de cada envio, a fatura é conferida. A baixa chega pelo webhook do Asaas. Fatura paga cancela o
  envio na fila.
- Uma mensagem por família, com todas as faturas vencidas (como na tela de Inadimplência).
- Promessa de pagamento em vigor (`CollectionContact.promised_date`) pausa a régua até o dia seguinte à
  data. Promessa vencida sem pagamento faz a régua voltar.
- Família em negociação com a secretaria (último contato "Em negociação" ou "Contestou a cobrança") fica
  fora da régua.

**Cadastro incompleto para cobrança:** nova lista na tela de Inadimplência com os responsáveis que o
Asaas não consegue notificar:

- sem e-mail
- sem celular
- sincronização com erro (`asaas_sync_status = failed`)

A secretaria corrige o cadastro, e o sistema sincroniza com o Asaas na hora.

**Pré-requisitos antes de ligar a régua:**

1. **Multa e juros:** resolver a pendência de `pendencias.md` (juros de 6% ao mês acima do limite legal e
   contrato sem cláusula de encargos). A régua mostra o valor atualizado para todas as famílias, várias
   vezes.
2. **Celular no Asaas:** `AsaasService::buildCustomerPayload()` envia o telefone do responsável no campo
   `phone`, que no Asaas é o telefone fixo. SMS e WhatsApp do Asaas usam `mobilePhone`, que hoje não é
   enviado. Na prática, só o e-mail deve estar chegando. Enviar `mobilePhone` quando o número for celular.
3. **Sincronização de clientes:** `asaas:sync-customers` está agendado em `app/Console/Kernel.php`, que
   não é carregado (item 3.1). Hoje o cadastro só é atualizado no Asaas quando uma cobrança nova é criada.
   Levar o agendamento para `routes/console.php` e sincronizar também ao salvar o responsável.
4. Conferir na conta do Asaas quais notificações estão ligadas e em quais dias, e ajustar o início da
   régua para não coincidir.

### 15.4 Assistente na cobrança

| A família diz | O assistente | Ferramenta |
| --- | --- | --- |
| "Já paguei" | Consulta o Asaas. Se está pago, agradece e encerra. Se não, explica o prazo de compensação; se a família insistir ou mandar comprovante, passa para a secretaria | `verificar_pagamento` (`AsaasService::syncPayment`) |
| "Pago dia 15" | Registra a promessa dentro do prazo máximo (decisão 7). Fora disso, passa para a secretaria | `registrar_promessa(data, valor?)` → `CollectionContact` "Prometeu pagar" |
| "Manda o link de novo" / "qual o PIX?" | Reenvia link e PIX atualizados | `reenviar_cobranca` (`CollectionMessage`) |
| "Quanto está?" | Informa as faturas em aberto e o valor atualizado | `consultar_debito` (`OverdueDebt`) |
| Parcelar, negociar, desconto, contestar, reclamar | Passa para a secretaria com o resumo | `transferir_para_secretaria` |
| "Não quero cobrança por aqui" | Confirma; a secretaria cobra por outro canal | `parar_contato(categoria: cobrança)` |

**Regras fixas da cobrança:**

- O assistente nunca dá desconto, nunca perdoa multa ou juros, nunca negocia parcelamento e nunca
  ameaça. Também não fala em negativação ou protesto.
- Ele só fala da dívida com o próprio responsável financeiro. Se outra pessoa responder pelo número, ele
  não informa valores e passa para a secretaria.
- Todo contato fica em `CollectionContact`, com `automated = true` (coluna nova), e aparece na tela de
  Inadimplência como "último contato" e "promessa", como já acontece com os contatos manuais.

---

## 16. Kit da matrícula e canal de e-mail

Algumas rematrículas de 2027 já foram feitas, várias delas direto em Matrículas. Essas famílias precisam
receber a rotina escolar, a lista de material, o contrato e o início das aulas. A escola está coletando os
e-mails dos responsáveis para enviar também por lá (10/12/2026).

### 16.1 O que vai no kit

| Parte | De onde vem | Personalizado |
| --- | --- | --- |
| **Guia do aluno do ano** (PDF gerado) | Modelo do kit (16.2) + dados da matrícula: série, turma e turno; início das aulas (`AcademicYear.start_at`); mensalidade e dia de vencimento (`Enrollment::tuitionBreakdown()`); contatos da escola | Sim |
| **Contrato de matrícula** (PDF gerado) | A view que já existe, `resources/views/enrollments/contract.blade.php`. Hoje ela só abre no navegador para imprimir; passa a ser gerada em PDF no servidor (dompdf) | Sim |
| **Lista de material da série** | Arquivo de Assistente › Documentos (7.4), escolhido pela série da turma | Por série |
| **Calendário e outros anexos do ano** | Documentos marcados "vai no kit" | Não |

O guia, o contrato e os anexos são enviados como arquivos separados. Juntar tudo em um PDF só exigiria
uma biblioteca de junção de PDFs, sem ganho para a família.

### 16.2 Modelo do kit (Ano letivo › aba "Kit da matrícula")

- **Textos de boas-vindas e da rotina:** editor com variáveis `{responsavel}`, `{aluno}`, `{serie}`,
  `{turma}`, `{turno}`, `{inicio_aulas}`, `{mensalidade}` e `{vencimento}`. Exemplos: horários,
  uniforme, alimentação, entrada e saída, primeiro dia.
- **Documentos que entram:** para todas as séries ou por série.
- **Incluir contrato:** sim ou não.
- **Mensagens de envio:** texto curto do WhatsApp, e assunto e corpo do e-mail.
- **Envio automático** ao confirmar a matrícula: ligado ou desligado (começa desligado).
- **Prévia:** gera o kit de uma matrícula escolhida sem enviar.

### 16.3 Quando o kit é enviado

- **Individual:** botões "Baixar kit" e "Enviar kit" (WhatsApp, e-mail ou os dois) na matrícula.
- **Em lote:** em Matrículas, filtro "ano 2027" + "kit não enviado" → "Enviar kit". É o que atende as
  rematrículas já feitas.
- **Automático** (depois que o envio manual estiver validado): quando a matrícula do ano é criada, pela
  conversão da ficha ou direto em Matrículas, com o modelo do kit ligado. O envio entra na fila da central
  de mensagens (15.1), na categoria `kit`.
- **Reenvio:** se a turma ou o plano mudar, o kit é gerado de novo e o registro guarda qual versão foi
  enviada.
- **Perguntas sobre o kit:** no WhatsApp, quem responde é o assistente, com o kit da família no contexto.

### 16.4 E-mail na central de mensagens

- **Canal:** `outbound_messages` ganha a coluna `channel` (`whatsapp` ou `email`). O e-mail sai por um
  Mailable em fila, com anexos.
- **Provedor e domínio:** um serviço transacional (decisão 11) com o domínio da escola verificado (SPF,
  DKIM e DMARC). Sem isso, os e-mails caem no spam. No `.env.example`, hoje, `MAIL_MAILER=log`.
- **Remetente e respostas:** o remetente é o endereço da secretaria no domínio da escola, e o `Reply-To` é
  a caixa que a secretaria lê. Nesta etapa, o assistente não responde e-mails: as respostas chegam à
  secretaria.
- **Status:** enviado ou falhou. Opcionalmente, devolução (bounce) pelo webhook do provedor. Abertura de
  e-mail não é confiável e não conta como "leu".
- **Tamanho:** até ~10 MB de anexos por e-mail. Arquivo maior vai como link temporário assinado.
- **Comunicados** (15.2) também podem sair por e-mail, com a mesma escolha de canal.

### 16.5 E-mails dos responsáveis

- **Qual e-mail é usado:** o do cadastro do responsável (`customers.email`). É o mesmo que vai para o
  Asaas.
- **Problema hoje:**
  - A ficha de rematrícula pede o e-mail, mas a conversão só o grava no responsável quando o cadastro
    está vazio (`PreEnrollmentConverter::customer()`). Um e-mail novo informado pela família não
    substitui o antigo.
  - A rematrícula feita direto em Matrículas não passa pela ficha.
- **Proposta:**
  - Na conversão, se o e-mail da ficha for diferente do cadastro, a secretaria escolhe entre manter e
    atualizar.
  - Lista "Responsáveis sem e-mail" no painel, para a secretaria completar com os e-mails que está
    recebendo.
  - No WhatsApp, o assistente pode pedir o e-mail e registrá-lo como **sugestão**. A secretaria confirma
    com um clique; o assistente não altera o cadastro sozinho.
- **Unicidade:** `customers.email` é único, então dois responsáveis com o mesmo e-mail não são aceitos. A
  tela precisa avisar em vez de falhar.

### 16.6 Assinatura do contrato

Hoje o contrato é impresso e assinado à mão. Opções:

1. **Impresso:** a família imprime, assina e entrega na secretaria ou no primeiro dia de aula.
2. **gov.br:** assinatura eletrônica avançada, gratuita (Lei 14.063/2020). A família assina o PDF no
   portal gov.br e devolve por e-mail ou WhatsApp, e a secretaria anexa à matrícula.
3. **Plataforma de assinatura** (Clicksign, ZapSign, D4Sign…): envio e retorno automáticos por webhook,
   com custo por documento. Fica para depois.

**Recomendação:** opções 1 e 2 agora. A matrícula ganha "contrato assinado em" (campo novo ou item da
etapa Documentos da matrícula), para a secretaria saber quem ainda não devolveu.

### 16.7 Registro

**`enrollment_kit_deliveries`:**

- `id`
- `enrollment_id`
- `channel`: whatsapp ou email
- `outbound_message_id`
- `files` (json: nome e hash de cada arquivo enviado)
- `sent_by` (nulo quando automático)
- `sent_at`
- `status`, `error`
- timestamps

A matrícula mostra "Kit enviado em … por WhatsApp e e-mail".

Opcionalmente, o contrato pode ser emitido como documento numerado (`IssuedDocument`, com o tipo novo
"Contrato de matrícula"), com código de verificação e conteúdo congelado. Assim se sabe exatamente qual
versão a família recebeu.

### 16.8 Antes de enviar o contrato em massa

- **Cláusula de suspensão:** o contrato diz "Em caso de inadimplência, a ESCOLA poderá suspender as
  atividades do aluno" (`resources/views/enrollments/contract.blade.php:389`). A Lei 9.870/1999, art. 6º,
  proíbe suspender provas, reter documentos e aplicar qualquer penalidade pedagógica por inadimplência.
- **Encargos:** falta a cláusula de multa e juros (`pendencias.md`, item 1).
- **CPF:** o contrato traz o CPF do responsável. O envio vai só para o próprio responsável, nunca para
  grupo, e o arquivo não é enviado para a API do assistente.

Revisar o contrato com o jurídico antes do primeiro envio em lote.

> Este item é um levantamento técnico e não substitui a orientação jurídica da escola.

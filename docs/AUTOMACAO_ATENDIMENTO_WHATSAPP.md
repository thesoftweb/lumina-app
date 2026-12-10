# Atendimento automatizado por WhatsApp: rematrícula, dúvidas e novatos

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

**Nunca vão para a API:** CPF, endereço, dados de saúde e necessidades especiais, dívidas, nem dados de
outras famílias.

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

- [ ] Migrations: `school_items`, `knowledge_items`, `assistant_documents`, `assistant_settings`
- [ ] Aba "Valores padrão" no Ano letivo
- [ ] Base de conhecimento, Documentos e Configurações no menu Assistente
- [ ] A secretaria cadastra o conteúdo inicial: valores de livros e fardamento 2027, as ~30 dúvidas mais
      comuns, lista de material por série, calendário

**Pronto quando:** a secretaria consegue cadastrar e editar tudo sozinha, e o conteúdo de 2027 está
completo.

### Fase 2: WhatsApp e registro de conversas (2 a 3 dias)

- [ ] Migrations: `whatsapp_conversations`, `whatsapp_messages`, colunas novas em `pre_enrollments` e
      `pre_enrollment_contacts`
- [ ] `EvolutionClient`, `PhoneMatcher`, `EvolutionWebhookController` (fora do CSRF, com token)
- [ ] Mensagem enviada pela secretaria pelo celular pausa a conversa
- [ ] Aba "Conversa" na ficha, botões de pausar e retomar, "Enviar mensagem" pelo painel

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

---

## 12. Decisões pendentes

| # | Decisão | Recomendação |
| --- | --- | --- |
| 1 | Política de desconto na rematrícula (7.5) | Opção 2: informar que existe condição e passar para a secretaria |
| 2 | Família com fatura vencida entra no contato diário? | Não: fica com a secretaria, que já usa a tela de Inadimplência |
| 3 | Formas de pagamento na Fase 6 | PIX + cartão parcelado para o kit de livros |
| 4 | O número do WhatsApp: o atual da secretaria ou um novo? | O atual (já aquecido). A secretaria continua usando no celular, e o assistente pausa quando ela responde |
| 5 | Quem recebe os avisos de transferência | Usuários com perfil de secretaria |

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
- **Custo:** custo por conversa e custo por rematrícula confirmada.

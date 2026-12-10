# Lumina multi-escola: um banco por escola (multi-database)

Plano para atender várias escolas com **uma instalação só** do Lumina, cada escola com o **seu próprio banco
de dados**. Este documento descreve a arquitetura, o que muda no código atual e o passo a passo para
implementar.

> Situação em 10/12/2026: o Lumina roda uma instalação por escola. Nada deste plano está implementado.

---

## 1. Por que um banco por escola

| Opção | Como funciona | Por que não (ou por que sim) |
| --- | --- | --- |
| Uma instalação por escola | Um código e um banco por cliente | Simples para começar, mas cada atualização, backup e monitoramento é multiplicado pelo número de escolas |
| Um banco para todas, separadas por `company_id` | Uma instalação e um banco | Exige `company_id` e filtro em ~50 tabelas, revisão de 34 campos únicos e um teste de isolamento por tela. Basta uma consulta esquecida para uma escola ver dados de alunos de outra |
| **Um banco por escola** (escolhida) | Uma instalação, um banco central e um banco por escola | O isolamento vem do banco separado. Os models e as telas atuais quase não mudam |

O que torna essa opção barata no Lumina:

- O código já parte do princípio de **uma empresa por banco**. `Company::current()` devolve a única empresa
  do banco, então continua funcionando sem mudança dentro do banco de cada escola.
- As 84 migrations atuais viram as migrations **do banco da escola**, sem alteração.
- As colunas `company_id` que já existem em algumas tabelas não atrapalham. Ficam sempre com a única empresa
  do banco.
- O CPF do responsável e os outros campos únicos continuam únicos **dentro da escola**, e a mesma família
  pode estar em duas escolas.

---

## 2. Arquitetura

```mermaid
flowchart LR
    subgraph Navegador
        A[escola-a.lumina.com.br]
        B[escola-b.lumina.com.br]
        C[central.lumina.com.br]
    end
    A --> APP[Uma instalação do Lumina]
    B --> APP
    C --> APP
    APP -->|identifica a escola pelo domínio| T{Tenancy}
    T --> DBA[(banco escola A)]
    T --> DBB[(banco escola B)]
    APP --> CEN[(banco central)]
```

### Banco central

Guarda só o que é da operação, nunca dados de alunos:

| Tabela | Conteúdo |
| --- | --- |
| `tenants` | Uma linha por escola: slug (ex.: `escola-a`), nome, situação (ativa, suspensa, teste), nome do banco e, opcionalmente, o servidor do banco |
| `domains` | Domínios de cada escola (`escola-a.lumina.com.br`, domínio próprio da escola) |
| `central_users` | Você e a equipe de suporte, que acessam o painel central |
| `tenant_health` | Resumo da saúde de cada escola: último webhook do Asaas, falhas, versão das migrations, último backup |
| `jobs`, `failed_jobs` | Fila única para todas as escolas, com a escola gravada em cada job |

### Banco de cada escola

Tudo o que existe hoje: empresa, usuários da secretaria e professores, alunos, matrículas, faturas,
documentos, agenda, sessões etc. Mais a tabela **`parameters`** (seção 5).

### 2.1 Onde ficam as configurações de banco

**O `.env` não muda quando entra uma escola.** Ele guarda só como acessar o servidor de banco e o banco
central:

```env
# Banco central: escolas, domínios, equipe de suporte, saúde
DB_CONNECTION=central
DB_HOST=127.0.0.1
DB_DATABASE=lumina_central
DB_USERNAME=lumina
DB_PASSWORD=********
```

O usuário `lumina` do MySQL tem permissão só nos bancos com prefixo `lumina_`. Nunca use o root:

```sql
GRANT ALL PRIVILEGES ON `lumina\_%`.* TO 'lumina'@'localhost';
```

**Qual banco é de cada escola fica na tabela `tenants`** do banco central:

```text
lumina_central.tenants
  id   slug       name              database          db_host   db_username   db_password   status
  1    ceci       CE Criança Int.   lumina_ceci       null      null          null          active
  2    escola-x   Escola X          lumina_escola_x   null      null          null          trial

lumina_central.domains
  domain                        tenant_id
  ceci.lumina.com.br            1
  portal.escolaceci.com.br      1      <- domínio atual da escola, mantido para QR Codes e links antigos
  escola-x.lumina.com.br        2
```

- `db_host`, `db_username` e `db_password` vazios querem dizer "o mesmo servidor e usuário do central".
  Eles só são preenchidos se um dia as escolas forem espalhadas em vários servidores. Nesse caso a senha
  fica criptografada.
- Entrar uma escola nova é criar uma linha, nunca editar o `.env` ou fazer deploy.

### 2.2 Como o sistema acha o banco de cada escola

O `config/database.php` tem duas conexões. A `tenant` não aponta para banco nenhum até a escola ser
identificada:

```php
'central' => [
    'driver' => 'mysql',
    'host' => env('DB_HOST'),
    'database' => env('DB_DATABASE'),
    'username' => env('DB_USERNAME'),
    'password' => env('DB_PASSWORD'),
    // ...
],

'tenant' => [
    'driver' => 'mysql',
    'host' => env('DB_HOST'),
    'database' => null,          // preenchido ao identificar a escola
    'username' => env('DB_USERNAME'),
    'password' => env('DB_PASSWORD'),
    // ...
],
```

O model `Tenant` (banco central) sabe se conectar:

```php
public function connect(): void
{
    config([
        'database.connections.tenant.database' => $this->database,
        'database.connections.tenant.host' => $this->db_host ?: config('database.connections.central.host'),
        // usuário e senha próprios, se preenchidos
    ]);

    DB::purge('tenant');                 // fecha a conexão da escola anterior, se houver
    DB::setDefaultConnection('tenant');  // todo o código atual passa a usar o banco da escola

    app()->instance(Tenant::class, $this);
}
```

Em toda requisição, um middleware identifica a escola pelo domínio e chama `connect()`:

```php
$domain = Domain::on('central')->where('domain', $request->getHost())->first();
abort_unless($domain && $domain->tenant->isActive(), 404);

$domain->tenant->connect();
```

Depois disso, `Student::all()`, `Company::current()` e todo o resto usam o banco da escola sem nenhuma
mudança. Os models do banco central (`Tenant`, `Domain`, `CentralUser`, `TenantHealth`) declaram
`protected $connection = 'central';`.

O mesmo `connect()` é usado também:

- nos **jobs da fila**: o job guarda o `tenant_id` e chama `connect()` antes de rodar (seção 7);
- nos **comandos** que percorrem as escolas (seção 2.3);
- nos **testes** de isolamento.

### 2.3 Como as migrations rodam em todos os bancos

As migrations ficam em duas pastas:

| Pasta | Conteúdo |
| --- | --- |
| `database/migrations/central` | `tenants`, `domains`, `central_users`, `tenant_health`, `jobs` |
| `database/migrations/tenant` | As 84 migrations atuais e todas as novas do sistema escolar |

Cada banco de escola tem a **própria tabela `migrations`**. Por isso o Laravel sabe, escola por escola, o
que já rodou e o que falta, mesmo que uma escola esteja atrasada em relação às outras.

O comando `tenants:migrate` percorre as escolas:

```php
// php artisan tenants:migrate {--tenant=*}
foreach ($this->tenants() as $tenant) {
    try {
        $tenant->connect();

        Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => 'database/migrations/tenant',
            '--force' => true,
        ]);

        $tenant->health()->update(['migrated_at' => now(), 'migration_error' => null]);
        $this->info("{$tenant->slug}: ok");
    } catch (Throwable $e) {
        // registra e segue: uma escola com problema não impede as outras
        $tenant->health()->update(['migration_error' => $e->getMessage()]);
        $this->error("{$tenant->slug}: {$e->getMessage()}");
    }
}
```

O deploy fica sempre igual:

```bash
php artisan migrate --database=central --path=database/migrations/central --force
php artisan tenants:migrate
```

Com muitas escolas:

- o comando roda várias escolas em paralelo (ou enfileira um job de migração por escola);
- o painel central lista as escolas com `migration_error` ou com migrations atrasadas;
- `--tenant=escola-x` permite rodar ou repetir uma escola só.

Do mesmo jeito existem `tenants:seed` e `tenants:run {comando}` (rodar qualquer comando em todas as escolas).

---

## 3. Pacote de tenancy ou implementação própria

Tudo o que está na seção 2 pode ser feito **sem pacote**: o Laravel troca de conexão em tempo de execução, e
o núcleo (identificar a escola, `connect()`, `tenants:migrate`, criar escola) cabe em algumas centenas de
linhas. Um pacote como o `stancl/tenancy` entrega isso pronto, ao custo de uma dependência e de conceitos
próprios.

| | Pacote (ex.: `stancl/tenancy`) | Implementação própria |
| --- | --- | --- |
| Fila, cache e arquivos por escola | Já resolvidos | Escritos e testados por nós |
| Transparência | Mais "mágica" | Cada linha conhecida |
| Atualizações do Laravel | Depende de o pacote acompanhar | Depende só de nós |
| Filament e Livewire | Ajustes conhecidos e documentados | Os mesmos ajustes, por conta própria |

**Decisão:** seguir o mesmo modelo usado no trabalho, onde já existe experiência de operação com cerca de 200
escolas. Em qualquer caso, os pontos abaixo são obrigatórios e cobertos por testes desde o primeiro dia
(seção 10):

| Ponto | O que garantir | Risco se falhar |
| --- | --- | --- |
| Fila | O job guarda o `tenant_id` e chama `connect()` antes de rodar | **O worker é um processo longo:** o job roda no banco da escola anterior |
| Cache | Toda chave tem o prefixo da escola (cache em Redis) | Uma escola lê o cache da outra, por exemplo `asaas.api_key` |
| Arquivos | A raiz dos discos `local` e `public` muda por escola, inclusive para os uploads temporários do Livewire | Logo, foto de aluno ou documento de uma escola aparece em outra |
| Estado em memória | Singletons e `static` que guardam empresa ou configuração são limpos ao trocar de escola | Dados da escola anterior em jobs e comandos |
| Conexão | Sempre `DB::purge('tenant')` ao trocar de escola | A conexão continua aberta no banco anterior |

## 4. Rotas: o que é central e o que é da escola

| Rota atual | Fica em | Observação |
| --- | --- | --- |
| `/` (site) | Escola | Hoje tem os dados do Centro Educacional Criança Inteligente fixos no HTML. Precisa vir dos dados da empresa, ou virar só um redirecionamento para o portal |
| `/admin` (painel Filament) | Escola | Usuários e permissões de cada escola ficam no banco dela |
| `/portal/*` | Escola | Sem mudança de lógica |
| `/webhooks/asaas` | Escola | Cada conta do Asaas aponta para o domínio da sua escola (seção 6) |
| `/verificar`, `/documentos-emitidos/*` | Escola | **Atenção:** os QR Codes dos documentos já impressos apontam para o domínio atual. A escola atual precisa continuar respondendo nesse domínio |
| `/api/{tenant}/*` | Escola | Já existe um `ResolveTenant` que busca a empresa pelo `slug`. Passa a identificar pelo domínio, e o middleware é removido |
| Painel central (novo) | Central | Criar, suspender e acompanhar escolas, entrar como suporte |

---

## 5. Tabela de parâmetros

Configurações que mudam de escola para escola saem do `.env` e passam para a tabela `parameters`, no banco
de cada escola.

```text
parameters
  id
  key          string, único      ex.: asaas.api_key
  value        text, nullable
  encrypted    boolean            true para chaves e tokens
  group        string             asaas, email, whatsapp, portal...
  description  string, nullable   texto de ajuda na tela
  timestamps
```

Parâmetros iniciais:

| Chave | Hoje vem de | Criptografado |
| --- | --- | --- |
| `asaas.api_key` | `ASAAS_API_KEY` | sim |
| `asaas.environment` | `ASAAS_ENVIRONMENT` | não |
| `asaas.webhook_token` | `ASAAS_WEBHOOK_SECRET` | sim |
| `asaas.webhook_id` | (novo) id do webhook cadastrado no Asaas | não |
| `asaas.invoice.billing_type` | `ASAAS_BILLING_TYPE` | não |
| `asaas.invoice.notify_customer` | `ASAAS_NOTIFY_CUSTOMER` | não |
| `mail.from.address` / `mail.from.name` | `MAIL_FROM_*` | não |

Como o código lê:

1. Um serviço `Parameters::get('asaas.api_key')` lê com cache e limpa o cache ao salvar.
2. Um bootstrapper de tenancy (`ParametersBootstrapper`) roda logo depois de identificar a escola e copia
   os parâmetros para o `config()`:
   `config(['asaas.api_key' => Parameters::get('asaas.api_key'), ...])`.
3. As **36 leituras de `config('asaas.*')`** que existem hoje continuam iguais.

Cuidados:

- **Criptografia:** os valores criptografados usam a `APP_KEY` da instalação. O backup do banco de uma escola
  só pode ser lido num servidor com a mesma `APP_KEY`. Guarde essa chave junto com a política de backup.
- **Cache:** a chave do cache precisa incluir a escola. O prefixo é aplicado no `connect()` (seção 3) e
  há um teste específico para isso (seção 10).
- **Valores padrão:** ao criar uma escola, o seeder grava todas as chaves com os valores padrão, para a tela
  nunca abrir com campos faltando.
- **Migração gradual:** configurações que já estão em colunas de `companies` (multa e juros, cláusulas do
  contrato, quem assina) podem continuar onde estão. Mova só o que hoje está no `.env`.

---

## 6. Asaas por escola

Cada escola tem a **própria conta do Asaas** e recebe direto nela.

### Chave e ambiente

Ficam nos parâmetros da escola (seção 5). A lógica de cobrança, conciliação, recibo e PIX não muda.

### Webhook

1. A conta do Asaas de cada escola aponta para `https://<domínio-da-escola>/webhooks/asaas`.
2. O sistema identifica a escola pelo domínio e carrega os parâmetros dela.
3. O `VerifyAsaasWebhookToken` compara o token recebido com o `asaas.webhook_token` da escola, que ele já lê
   do `config()`.
4. O processamento (`ProcessAsaasWebhookEvent::dispatch()->afterResponse()`) roda na mesma requisição, com a
   escola já identificada. Se passar para uma fila de verdade, o job guarda o `tenant_id` e chama
   `connect()` antes de rodar.

### Configuração pela escola

Nova tela **Parâmetros › Asaas** no painel. Ao salvar a chave:

1. testa a conexão (reaproveita o comando `TestAsaasConnection`);
2. cadastra o webhook na conta da escola pela API do Asaas, com um token gerado. Confirmar o endpoint de
   webhooks da API v3 na documentação do Asaas;
3. grava `asaas.webhook_id` e `asaas.webhook_token`;
4. mostra "Asaas conectado".

### Monitoramento

O Asaas **suspende a fila de webhooks** de uma conta depois de falhas seguidas. Enquanto estiver suspensa,
os pagamentos daquela escola não dão baixa. Por isso:

- cada webhook recebido atualiza `tenant_health.last_webhook_at` no banco central;
- falhas ao criar cobrança ou ao chamar o Asaas incrementam um contador da escola;
- o painel central lista as escolas sem webhook há mais de X dias, com falhas recentes ou com a chave
  recusada.

### Mais adiante: subcontas

Se você virar conta principal no Asaas (white label), a conta da escola pode ser criada pela API, já com a
chave, e o split pode descontar a sua mensalidade de cada pagamento. Isso depende de acordo comercial com o
Asaas e não faz parte da primeira versão.

---

## 7. Filas e rotinas agendadas

- **Fila:** uma fila única, com a tabela de jobs no banco central (ou Redis). Cada job guarda o `tenant_id` e chama
  `connect()` antes de rodar; ao terminar, a conexão é limpa para o próximo job.
- **Conciliação diária (`asaas:reconcile`):** hoje roda às 3h numa instalação. Com várias escolas, um comando
  central percorre as escolas ativas e enfileira **um job por escola**, espalhados no tempo, para não chamar
  todas ao mesmo tempo.
- Toda rotina agendada nova segue o mesmo padrão: um comando central que distribui jobs por escola.

---

## 8. Painel Filament com tenancy

Pontos de atenção conhecidos ao usar Filament com um banco por tenant:

1. O painel `/admin` recebe os middlewares de identificação da escola e de bloqueio nos domínios centrais,
   **marcados como persistentes**, para valerem também nas requisições do Livewire.
2. A rota de atualização do Livewire (`/livewire/update`) precisa identificar a escola. Ela é registrada de
   novo com o middleware de tenancy.
3. Os uploads temporários do Livewire (logo, foto do aluno, arquivos do kit) precisam ir para o `storage` da
   escola.
4. O helper `asset()` não muda por escola: CSS, JS e imagens do sistema são comuns a todas as
   escolas. Só os arquivos enviados pela escola ficam separados.
5. Logo da escola: hoje fica no disco `public`. Com o `storage` separado por escola, é mais simples servir o
   logo por uma rota da escola ou usar o `Company::logoDataUri()`, que já existe, do que manter links
   simbólicos por escola.
6. Um **painel central** separado (`central.lumina.com.br/admin`) para você: lista de escolas, criar,
   suspender, saúde e "entrar como suporte" (acesso temporário ao painel da escola).

---

## 9. Criação de uma escola nova

Comando ou ação no painel central. Passos automáticos:

1. cria o registro em `tenants` e o domínio (`<slug>.lumina.com.br`);
2. cria o banco `lumina_<slug>`;
3. roda as migrations da escola;
4. roda os seeders **base**: estados, cidades, permissões, disciplinas, perfis e parâmetros padrão. Os seeders
   de exemplo (clientes, alunos, turmas, matrículas, bimestres de 2026/2027) ficam fora;
5. cria a empresa com os dados informados (nome, CNPJ, telefone, e-mail);
6. cria o primeiro usuário administrador da escola e envia o link para ele definir a senha;
7. grava em `tenant_health` que a escola foi criada.

Depois, a própria escola configura o Asaas (seção 6), o ano letivo, os bimestres, as turmas e os planos pelo
painel.

---

## 10. Testes

- **Suíte atual (330 testes):** continua rodando no contexto de uma escola. O `TestCase` inicializa um tenant
  de teste apontando para o banco de testes, ou roda sem tenancy, com o banco de testes fazendo o papel do
  banco da escola.
- **Nova suíte de isolamento**, com duas escolas reais (dois bancos sqlite):
  - um usuário da escola A não entra no painel da escola B;
  - o portal da escola A não encontra a família da escola B;
  - o cache da escola A não devolve o parâmetro da escola B, principalmente `asaas.api_key`;
  - o webhook com o token da escola A é recusado no domínio da escola B;
  - um job enfileirado pela escola A roda no banco da escola A;
  - arquivos enviados pela escola A não aparecem no `storage` da escola B.
- **Criação de escola:** o comando cria o banco, as migrations, os parâmetros e o primeiro usuário, e a escola
  abre o painel vazia.

---

## 11. Operação

| Tema | Como fica |
| --- | --- |
| Atualização | Um deploy só: código, `composer install`, `php artisan migrate` (central) e `php artisan tenants:migrate` (todas as escolas). As migrations precisam ser seguras para rodar em muitos bancos; se uma escola falhar, o deploy registra qual e continua as outras |
| Backup | Um dump por banco (central e cada escola) mais o `storage` de cada escola. Restauração testada periodicamente. A `APP_KEY` é guardada à parte |
| Monitoramento | Serviço de erros (Sentry, Flare ou similar) com a escola em cada erro, mais o `tenant_health` no painel central |
| Infra | Redis para cache, fila e, se quiser, sessão. MySQL com um banco por escola. Workers da fila e o agendador rodando o tempo todo |
| Suspensão | Escola suspensa: o domínio mostra uma página de aviso e as rotinas agendadas pulam essa escola. Os dados continuam intactos |
| LGPD | Cada banco contém dados de menores de uma escola só. O contrato com a escola inclui o termo de tratamento de dados, e o painel central não mostra dados de alunos |

---

## 12. Passo a passo de implementação

As estimativas supõem o ritmo de trabalho atual e podem variar bastante.

### Fase 0: preparar a instalação atual (≈ 1 semana)

Vale também para o modelo de uma instalação por escola.

- [ ] Tirar os dados fixos da escola atual: página inicial (`welcome.blade.php`), logos `positive.png` e
      `logo_mobile.png`, nome de reserva no layout do portal. Tudo passa a vir de `Company`.
- [ ] Separar os seeders: **base** (estados, cidades, permissões, disciplinas, perfis) e **exemplo**
      (clientes, alunos, turmas, matrículas, bimestres com datas fixas).
- [ ] Criar a tabela `parameters`, o serviço `Parameters` e a tela **Parâmetros › Asaas**. A chave do Asaas
      sai do `.env`.
- [ ] Gravar a falha de cobrança na fatura e mostrar o motivo para a secretaria.
- [ ] Recuperação de senha no login do painel.
- [ ] Rodar os testes no GitHub a cada PR.

### Fase 1: base de tenancy (≈ 1 semana)

- [ ] Conexões `central` e `tenant` no `config/database.php` e usuário do MySQL com permissão só em
      `lumina_%` (seção 2.1).
- [ ] Banco central com `tenants`, `domains`, `central_users` e `tenant_health`, nas migrations de
      `database/migrations/central`.
- [ ] Mover as migrations atuais para `database/migrations/tenant`.
- [ ] Model `Tenant` com `connect()` e middleware que identifica a escola pelo domínio (seção 2.2).
- [ ] Comandos `tenants:migrate`, `tenants:seed` e `tenants:run`, com relatório por escola (seção 2.3).
- [ ] Separação por escola de cache (Redis), arquivos e fila, e limpeza do estado em memória (seção 3).
- [ ] Criar o `ParametersBootstrapper`, que copia os parâmetros para o `config()` logo depois do `connect()`.
- [ ] Dividir as rotas em centrais e da escola (seção 4), com identificação por domínio.
- [ ] Adaptar o `TestCase` para a suíte atual continuar passando.

### Fase 2: painel, portal e Asaas (≈ 1 a 1,5 semana)

- [ ] Filament com tenancy: middlewares persistentes, rota do Livewire, uploads, logo (seção 8).
- [ ] Portal, documentos e verificação de documentos respondendo pelo domínio da escola.
- [ ] Trocar o `ResolveTenant` da API pela identificação por domínio.
- [ ] Webhook do Asaas por domínio, com token da escola. Cadastro automático do webhook ao salvar a chave.
- [ ] Conciliação diária distribuída em um job por escola.

### Fase 3: criação de escolas e painel central (≈ 1 semana)

- [ ] Comando e ação de criar escola (seção 9).
- [ ] Painel central: lista de escolas, situação, saúde, suspender e reativar, entrar como suporte.
- [ ] `tenant_health` atualizado pelo webhook, pelas falhas de cobrança e pelo backup.
- [ ] Página de escola suspensa.

### Fase 4: testes de isolamento e migração da escola atual (≈ 0,5 a 1 semana)

- [ ] Suíte de isolamento entre duas escolas (seção 10).
- [ ] Migrar a escola atual (veja a seção 13).
- [ ] Ensaio completo em homologação: criar uma escola de teste, configurar o Asaas em sandbox, matricular,
      gerar cobrança, pagar o PIX, receber o webhook e emitir o recibo.

### Fase 5: operação (contínua)

- [ ] Backups por banco com restauração testada.
- [ ] Monitoramento de erros com a escola identificada.
- [ ] Script de deploy com `tenants:migrate` e relatório por escola.
- [ ] Manual de uso para secretaria, professores e famílias.
- [ ] Contrato e termo de tratamento de dados (LGPD).

**Total estimado:** de 4,5 a 5,5 semanas, sendo cerca de 1 semana da fase 0, que já vale para o modelo atual.

---

## 13. Migração da escola atual

A escola atual vira a primeira escola, sem converter dados:

1. Backup completo do banco e do `storage`.
2. Criar o banco central e rodar as migrations centrais.
3. Criar a linha da escola em `tenants` com `database` igual ao nome do **banco atual**. Nenhum dado é
   copiado ou convertido.
4. Cadastrar como domínios da escola o **domínio atual** (para os QR Codes já impressos e os links do portal
   continuarem funcionando) e o subdomínio novo.
5. Mover o `storage` atual para a pasta da escola.
6. Gravar os parâmetros a partir do `.env` atual (chave do Asaas, ambiente, token do webhook).
7. Rodar `tenants:migrate` para criar a tabela `parameters` e o que mais for novo.
8. Conferir: login no painel, portal, PIX em sandbox, webhook, emissão e verificação de documento.
9. Manter o backup do passo 1 até a escola rodar alguns dias sem problemas.

---

## 14. Decisões em aberto

- [ ] Pacote ou implementação própria: seguir o modelo do trabalho (seção 3).
- [ ] Domínio do produto e padrão dos subdomínios. As escolas poderão usar domínio próprio?
- [ ] Onde ficam os parâmetros da escola: no banco da escola (proposto) ou no banco central?
- [ ] Hospedagem: um servidor para todas as escolas ou separado por região ou porte?
- [ ] A página inicial (site da escola) faz parte do produto ou vira só a entrada do portal?
- [ ] Como cobrar as escolas: boleto mensal ou split do Asaas (subcontas)?

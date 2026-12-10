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

**Feito em 10/12/2026:** limite de 10 tentativas erradas a cada 15 minutos por endereço de rede. Reduz o
teste de CPFs em sequência, mas **não resolve** o item: quem já sabe o CPF continua entrando.

### 3. Celular do responsável no Asaas: reenviar os cadastros

**Corrigido no código (10/12/2026):** o celular passa a ir no campo `mobilePhone` do Asaas, usado nas
notificações por SMS e WhatsApp; `phone` fica só para telefone fixo. Antes, o celular ia como fixo, e o
Asaas só conseguia avisar por e-mail. Se o Asaas recusar um número, o cadastro é reenviado como antes.

**Falta, depois do deploy:**

- [ ] Conferir na conta do Asaas (Minha conta › Notificações) quais avisos por SMS e WhatsApp estão ligados
      e se têm custo. Famílias em atraso podem começar a receber.
- [ ] Avisar a secretaria.
- [ ] Reenviar os cadastros: `php artisan asaas:sync-customers --force --limit=1000`. Sem isso, cada
      responsável só é atualizado quando sair uma cobrança nova para ele.

### 5. Matrícula e rematrícula depois da retirada da pré-matrícula

**Situação (10/12/2026):** a pré-matrícula (fichas e links públicos) foi retirada. A rematrícula é uma
matrícula nova do aluno antigo, e a tela **Rematrículas** lista quem falta (`docs/MATRICULA_E_REMATRICULA.md`).

**No deploy:**

- [ ] Fazer **backup do banco antes**: a migration apaga as fichas, os contatos e as vagas.
- [ ] Conferir em **Ano letivo › Valores padrão** as taxas de matrícula copiadas das antigas vagas.

**Em aberto:**

- [x] Ativar em lote as matrículas "Reservadas" (10/12/2026): ação **Ativar matrículas** na tela de
      Matrículas. Falta usá-la antes do início das aulas.
- [ ] No fim do ano, as matrículas do ano anterior continuam "Ativas". Avaliar uma ação em lote para
      concluí-las.
- [ ] Matrículas de 2027 feitas à mão antes desta mudança não guardam o responsável na matrícula, e a
      cobrança de eventos lê esse campo. Corrige-se no servidor com
      `php artisan enrollments:sync-customer-ids`, que só preenche o que está vazio.
- [ ] A tela Rematrículas não registra contatos nem "não vai continuar" (previsto no atendimento por
      WhatsApp).
- [x] Página inicial (10/12/2026): o formulário que não enviava nada deu lugar ao botão de WhatsApp, com o
      telefone de Empresa › Dados da instituição.
- [ ] Página inicial: o CEP exibido (58303-666) difere do cadastro da instituição (58302-666). Conferir qual
      é o certo.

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

### 4. Agendamentos do `app/Console/Kernel.php` não rodavam

**Decisão (10/12/2026):** a geração de cobranças continua **manual**, e nenhum agendamento novo foi criado:
cada cobrança já atualiza o responsável no Asaas, e os pagamentos chegam pelo webhook e pelo
`asaas:reconcile` diário. O `Kernel.php` foi removido.

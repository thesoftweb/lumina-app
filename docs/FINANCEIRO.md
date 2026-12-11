# Financeiro: contas a pagar, contas a receber e fluxo de caixa

Plano aprovado em 11/12/2026. Objetivo: não perder o controle do dinheiro e saber com antecedência como o caixa vai
ficar nos próximos meses.

## Situação

| Etapa | Situação |
| --- | --- |
| PR 1: Base e contas a pagar | Feito |
| PR 2: Recebimentos no caixa | Feito |
| PR 3: Previsibilidade e relatórios | Feito |

## Decisões

- **Quem usa:** admin e secretaria, com acesso completo (lançar, dar baixa, ver saldos e relatórios). Professor não vê
  nada do financeiro.
- **Contas financeiras da escola:**
  - **Asaas:** PIX e boletos das famílias.
  - **Cora:** banco principal.
  - **PagBank:** maquininha de cartão.
  - **Caixa físico:** dinheiro na secretaria.
- **Folha de pagamento:** cada funcionário é um favorecido, com o salário lançado como conta recorrente própria na
  categoria *Pessoal › Salários*.
  - Os encargos (INSS, FGTS, DAS) são contas recorrentes à parte.
  - 13º e férias entram como contas anuais, para aparecer na previsão de novembro e dezembro.
  - Assim dá para ver quem já recebeu no mês e quanto a folha pesa sobre a receita.
- **Previsão de recebimento:** mostra as duas linhas.
  - **"Se todos pagarem":** a linha cheia.
  - **"Esperado":** descontada a inadimplência histórica da escola, que é o percentual do valor vencido nos
    últimos 12 meses que não foi pago até 30 dias depois do vencimento.

## Como fica hoje (antes deste trabalho)

- **Contas a receber:** existem as faturas (`invoices`) e as baixas (`invoice_payments`), com integração com o
  Asaas, multa e juros, e régua de cobrança. As mensalidades são geradas em lote por matrícula (ex.: 12 meses).
- **Contas a pagar:** não existem.
  - Há só o cadastro de Fornecedores, sem uso.
  - Há a tabela `account_plans` (plano de contas), sem tela.
- **Painéis financeiros:** contam faturas pagas pela data de alteração do registro e somam o valor cheio da fatura.
  Não batem com o banco.
- **Saldo:** não há saldo por conta nem fluxo de caixa.

## Modelo de dados

| Tabela | Para quê |
| --- | --- |
| `account_plans` (existente, ampliada) | Plano de contas em dois níveis (`parent_id`), tipo receita ou despesa, ativo. Vem com uma lista padrão para escola. |
| `financial_accounts` | Asaas, Cora, PagBank e Caixa, com tipo, saldo inicial e data do saldo inicial. PagBank guarda as taxas e o prazo de repasse do débito e do crédito. |
| `suppliers` (existente, ampliada) | Vira "Fornecedores e favorecidos", com tipo: fornecedor, funcionário ou órgão público. |
| `bills` | Conta a pagar: favorecido, categoria, descrição, nº do documento, competência, vencimento, valor, parcela (n/total), boleto ou PIX copia e cola, anexo e situação. |
| `bill_recurrences` | Modelo das contas fixas: aluguel, salários, internet, contador. Mensal ou anual, com dia do vencimento, valor, início e fim. Um comando diário gera as contas dos próximos 3 meses. |
| `financial_movements` | Toda entrada e saída real de dinheiro: conta, data, entrada ou saída, valor, categoria e origem (baixa de fatura, baixa de conta, transferência, receita avulsa ou ajuste). O saldo de cada conta sai daqui. |

Situações da conta a pagar: a vencer, vence hoje, vencida, paga e cancelada.

## Entregas (um PR por etapa)

### PR 1: Base e contas a pagar

- Telas: plano de contas, contas financeiras, favorecidos (fornecedor, funcionário ou órgão).
- Contas a pagar:
  - **Lançamento:** avulso, parcelado (ex.: 3x) ou recorrente.
  - **Baixa:** data, valor pago, juros ou desconto, conta de saída e comprovante. A baixa gera a saída em
    `financial_movements`.
  - **Desfazer baixa e cancelar.**
  - **Filtros:** vencidas, desta semana, por categoria e por favorecido.
- Recorrências: comando diário que mantém os próximos 3 meses gerados. Mudança de valor vale para as próximas.
- Alertas:
  - **No painel:** contas vencidas, contas que vencem hoje e contas dos próximos 7 dias.
  - **Por e-mail:** um e-mail diário para admin e secretaria, enviado pela Resend, só quando houver algo.
- Saldo atual por conta no painel. Nesta etapa conta só as saídas; as entradas chegam no PR 2.

### PR 2: Recebimentos no caixa

- **Baixas de faturas viram entradas:** cada baixa gera uma entrada na conta certa.
  - PIX e boleto do Asaas entram no **Asaas**.
  - Dinheiro entra no **Caixa**.
  - Cartão entra no **PagBank**.
  - Transferência entra na **Cora**.
  - A secretaria pode trocar a conta na hora da baixa.
- **Histórico:** importação das baixas já feitas desde a data do saldo inicial.
- **Taxas:**
  - **Asaas:** grava o valor líquido (`netValue` do webhook). A taxa vira despesa *Taxas bancárias*.
  - **PagBank:** calcula a taxa pela configuração da conta. O dinheiro aparece como "a receber da maquininha" até
    a data do repasse (D+1 ou D+30).
- **Receitas avulsas sem aluno:** uniforme, aluguel de espaço, doação.
- **Transferências entre contas:** saque do Asaas para a Cora, depósito do caixa na Cora.
- **Ajuste de saldo:** para bater com o extrato, com motivo obrigatório.
- **Painéis atuais corrigidos:** usar a data e o valor real do pagamento.

### PR 3: Previsibilidade e relatórios

- **Fluxo de caixa realizado:** entradas e saídas por mês, por categoria e por conta.
- **Fluxo de caixa projetado:** dia a dia nos próximos 3 a 6 meses.
  - **Entradas previstas:** faturas em aberto, linha "se todos pagarem" e linha "esperado".
  - **Meses ainda sem fatura:** estimativa pelas matrículas ativas.
  - **Repasses futuros do PagBank** também entram.
  - **Saídas previstas:** contas lançadas e recorrentes.
  - **Alerta:** quando o saldo projetado for ficar negativo.
- **Resultado do mês (DRE simples):** receitas menos despesas por categoria, mês a mês, e comparação com o ano
  anterior. Exportação em Excel.
- **Indicadores:** inadimplência (%), custo por aluno, peso da folha sobre a receita e despesas que mais cresceram.

### Depois

- Importação do extrato bancário (OFX da Cora) para conferência automática.

### Pendências de decisão

- **Salários visíveis para a secretaria (aguardando a direção decidir).** Como a secretaria tem acesso completo ao
  financeiro, ela vê os salários de cada funcionário: nas contas a pagar, nas contas fixas, no extrato das contas e na
  linha *Pessoal* do resultado do mês.
  - **Proposta:** deixar a categoria *Pessoal* (salários, encargos, 13º e férias, benefícios, pró-labore) visível só
    para o admin.
    - A secretaria não veria nem lançaria essas contas.
    - Nos relatórios, veria só o total do grupo, sem o detalhe por funcionário.
  - **Enquanto não houver decisão:** fica como está, com a secretaria vendo tudo.

## Como usar

### Primeiro acesso (depois de publicar)

1. `php artisan migrate` cria as tabelas, o plano de contas padrão e as quatro contas (Caixa, Asaas, Cora e
   PagBank), todas com saldo inicial zero na data da publicação.
2. Em **Financeiro › Contas e saldos**, edite cada conta. Ponha o saldo do extrato e a data desse saldo.
   - O saldo inicial é o do fim do dia anterior à data informada.
   - Na PagBank, informe também a taxa e o prazo de repasse do débito e do crédito.
3. Em **Configurações › Plano de contas**, ajuste as categorias se precisar. As que vieram com o sistema não podem
   ser excluídas, só desativadas.
4. Em **Cadastros › Fornecedores e funcionários**, cadastre quem recebe: fornecedores, funcionários e órgãos públicos.
5. Em **Financeiro › Contas fixas**, cadastre o que se repete.
   - Mensal: aluguel, salários (uma por funcionário), encargos, internet, contador.
   - Anual: 13º, férias, IPTU.
   - O sistema lança as contas dos próximos 3 meses e mantém isso todo dia.

### No dia a dia

- **Financeiro › Contas a pagar:**
  - **Lançar conta:** avulsa ou parcelada. Anexe o boleto ou a nota.
  - **Dar baixa:** data, conta de onde saiu o dinheiro, juros ou desconto, e o comprovante.
  - **Várias de uma vez:** marque as contas e use "Dar baixa nas selecionadas" (ex.: salários do mês).
  - **Corrigir:** "Desfazer baixa" volta a conta para em aberto e apaga a saída do extrato.
  - **Cancelar:** a conta sai das pendências, mas fica no histórico.
- **Painel:** mostra as contas vencidas, o que vence em 7 dias e o saldo disponível hoje. O menu "Contas a pagar"
  mostra quantas estão vencidas.
- **E-mail:** todo dia às 7h, admin e secretaria recebem o resumo das contas vencidas, das que vencem hoje e das dos
  próximos 7 dias. Só sai se houver alguma. Precisa do e-mail configurado (veja `docs/ACESSO_DO_PROFESSOR.md`,
  seção da Resend).
- **Contas e saldos:** "Extrato" mostra as entradas e saídas de cada conta.

### Recebimentos no caixa

- **Toda baixa de fatura entra sozinha numa conta:**
  - **Dinheiro:** entra no Caixa.
  - **PIX, boleto ou cartão pagos pela cobrança do Asaas:** entram no Asaas. A taxa do Asaas (valor menos o valor
    líquido) vira saída na categoria *Taxas bancárias e do Asaas*.
  - **Cartão na maquininha:** entra na PagBank no dia do repasse (débito D+1, crédito D+30, conforme a conta). A
    taxa vira saída em *Taxas de cartão*. Até o repasse, o valor aparece em "A receber".
  - **PIX direto, transferência e cheque:** entram no primeiro banco (Cora).
- **Na tela da fatura**, "Receber pagamento" tem o campo **"Entrou na conta"**. Ele sugere a conta pela forma de
  pagamento, e a secretaria pode trocar.
- **Desfazer ou estornar o pagamento, ou excluir a fatura,** tira a entrada do caixa.
- **Categoria da entrada:** vem do tipo da fatura (mensalidade, matrícula, material, evento; o resto em *Outras
  receitas*).
- **Na tela "Contas e saldos":**
  - **"Receita avulsa":** dinheiro sem fatura (uniforme, aluguel de espaço, doação).
  - **"Transferência":** saque do Asaas para a Cora, depósito do caixa no banco. Não conta como receita nem despesa.
  - **"Ajustar saldo"** (em cada conta): informe o saldo do extrato num dia. O sistema lança a diferença com o
    motivo.
  - **"Mais › Importar recebimentos":** lança as baixas antigas que ainda não estão em nenhuma conta. A migração já
    faz isso uma vez.
- **No extrato,** os lançamentos feitos à mão podem ser excluídos. Os automáticos se corrigem pela fatura ou pela
  conta a pagar.

### Previsão e relatórios

- **Financeiro › Fluxo de caixa** (3, 6 ou 12 meses):
  - **Ponto de partida:** o saldo de hoje de todas as contas ativas.
  - **Entradas previstas:**
    - faturas em aberto, no dia do vencimento;
    - mensalidades das matrículas ativas que ainda não têm fatura, estimadas pelo valor da última mensalidade e
      pelo dia de pagamento da matrícula, até o fim do ano letivo;
    - repasses futuros do cartão.
  - **Saídas previstas:** contas a pagar em aberto (as vencidas contam hoje) e contas fixas, inclusive as ainda não
    lançadas.
  - **Duas linhas:**
    - **"Se todos pagarem":** soma tudo, inclusive as faturas vencidas.
    - **"Esperado":** desconta das faturas a vencer a inadimplência histórica e não conta as vencidas.
  - **Alerta:** aparece quando o saldo esperado fica negativo, com o dia e o menor valor.
  - **Abaixo:** tabela por mês e o realizado dos últimos 6 meses.
- **Financeiro › Resultado do mês:**
  - **O que mostra:** receitas menos despesas por categoria, mês a mês, com o total do ano e o ano anterior.
  - **Regime de caixa:** conta a data em que o dinheiro entrou ou saiu. Transferências e ajustes de saldo não
    entram.
  - **"Exportar Excel":** baixa a tabela.
  - **Indicadores:**
    - **inadimplência:** quanto das faturas vencidas nos últimos 12 meses não foi pago até 30 dias depois do
      vencimento;
    - **custo por aluno:** despesas do mês passado ÷ matrículas ativas;
    - **peso da folha:** grupo Pessoal ÷ receitas, nos últimos 12 meses;
    - **despesas que mais cresceram:** média dos últimos 3 meses contra os 3 anteriores.
- **Painel:** também mostra o menor saldo previsto nos próximos 3 meses.

### Agendamentos (cron do servidor rodando `schedule:run`)

| Horário | Comando | O que faz |
| --- | --- | --- |
| 00:30 | `finance:generate-recurring` | Lança as contas fixas até o fim do 3º mês à frente |
| 07:00 | `finance:due-bills-digest` | Envia o resumo das contas a pagar por e-mail |

## Onde está no código

- Regras: `App\Services\Finance\Bills` (lançar, parcelar, baixa, desfazer, cancelar) e
  `App\Services\Finance\Recurrences` (contas fixas).
- Saldo: `FinancialAccount::balance()`; entradas e saídas em `financial_movements` (`FinancialMovement`).
- Plano de contas e contas padrão: `App\Support\Finance\FinanceDefaults` (as categorias com `key` são usadas pelo
  sistema).
- Telas: `app/Filament/Resources/Bills`, `BillRecurrences`, `FinancialAccounts`, `AccountPlans`, `Suppliers`;
  painel: `App\Filament\Widgets\BillsOverviewWidget`.
- Recebimentos: `App\Services\Finance\InvoicePaymentLedger` (chamado pelos eventos do `InvoicePayment`); taxa do
  Asaas em `PaymentSynchronizer::feeFor()`.
- Lançamentos manuais: `App\Services\Finance\CashMovements` e
  `App\Filament\Resources\FinancialAccounts\Actions\CashActions`.
- Previsão: `App\Services\Finance\CashFlow`; inadimplência: `App\Services\Finance\DelinquencyRate`; resultado e
  indicadores: `App\Services\Finance\MonthlyResult`.
- Telas: `App\Filament\Pages\CashFlowPage` (gráfico em `App\Filament\Widgets\CashProjectionChart`) e
  `App\Filament\Pages\MonthlyResultPage`.
- Testes: `tests/Feature/FinanceBillsTest.php`, `tests/Feature/FinanceCashTest.php` e
  `tests/Feature/FinanceForecastTest.php`.

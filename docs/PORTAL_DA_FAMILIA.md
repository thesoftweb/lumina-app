# Portal da Família

Endereço: `/portal/login`. É a área em que o responsável financeiro acompanha faturas, alunos, agenda e
contato. Não usa o login do painel administrativo.

## Acesso

- O responsável entra com o **CPF** e a **data de nascimento de um dos filhos** que tenham matrícula.
  O CPF pode estar gravado com ou sem pontuação.
- Se o CPF ou a data estiverem errados, a mensagem é sempre a mesma. Assim o portal não revela quais
  CPFs têm cadastro.
- Depois de 10 tentativas erradas, aquele endereço de rede fica bloqueado por 15 minutos.
- A sessão guarda apenas o id do responsável (`portal_customer_id`). Ao entrar, a sessão é renovada.
  "Sair" encerra a sessão (POST em `/portal/sair`).
- As páginas passam pelo middleware `EnsurePortalCustomer`:
  - sem sessão, a pessoa volta para a tela de acesso;
  - nas chamadas em JSON, a resposta é 401.
- Faturas, matrículas, recibos e documentos de outra família respondem 404.

## Páginas

| Página | Rota | O que mostra |
| --- | --- | --- |
| Início | `/portal/aluno` | Faturas vencidas com o total atualizado, a próxima fatura, os próximos avisos e os cartões dos filhos |
| Faturas | `/portal/faturas` | Abas "A pagar" e "Pagas"; filtro por filho (`?aluno=`); faturas canceladas não aparecem |
| Alunos | `/portal/matriculas` | Matrículas de cada filho (situação real, ano letivo, número e data), frequência, boletim, guia, contrato e documentos do kit |
| Agenda | `/portal/agendas` | Avisos e eventos das turmas com matrícula ativa: "Próximos" primeiro, "Anteriores" recolhidos; selo "Novo" no que foi publicado nos últimos 7 dias |
| Evento | `/portal/eventos/{evento}` | Descrição, data, valor e prazo; uma linha por filho com "Contribuir com PIX" ou "Pago em dd/mm" e o recibo |
| Meus dados | `/portal/meus-dados` | Cadastro atual e pedido de atualização do celular e do e-mail |

### Situação e valor das faturas

| Situação | Quando aparece |
| --- | --- |
| Paga | Fatura quitada |
| Vencida | Saldo em aberto com vencimento já passado |
| Pago em parte | Fatura parcial ainda dentro do prazo |
| Em aberto | Demais faturas a vencer |

- O título traz o tipo da cobrança. Nas mensalidades, inclui também o mês: "Mensalidade de dezembro/2026".
- Até o vencimento, o valor mostrado é o saldo, já com o desconto.
- Fatura vencida mostra o valor atualizado estimado (`LateFeeCalculator`), calculado sobre o valor cheio
  com multa e juros. O valor exato aparece no app do banco.

## PIX com confirmação automática

1. "Pagar com PIX" abre o QR Code e o código copia e cola. Se a fatura ainda não tem cobrança no Asaas,
   ela é criada nesse momento.
2. Com a janela aberta, a tela consulta `/portal/faturas/{id}/situacao` a cada 5 segundos.
   - Em geral, o webhook do Asaas dá baixa na fatura em segundos.
   - Depois dos primeiros 30 segundos, uma consulta a cada 30 segundos leva `?verificar=1`. Nesse caso,
     o sistema também consulta o Asaas (`syncPayment`), no máximo uma vez a cada 20 segundos por fatura.
3. Quando o pagamento é confirmado, a janela mostra "Pagamento confirmado!". Ao fechar, a página
   recarrega com a fatura em "Pagas".
4. Quando a pessoa volta do app do banco para o navegador, a tela confere na hora:
   - com a janela do PIX aberta, consulta a fatura;
   - sem a janela, consulta `/portal/faturas-em-aberto` e recarrega se alguma fatura foi paga.
5. Depois de 20 minutos sem confirmação, as consultas param e aparece um aviso.

## Documentos

- **Recibo:** disponível em cada pagamento de fatura paga. O mesmo pagamento devolve sempre o mesmo
  recibo. Os recibos emitidos pelo portal ficam com "Emitido por" vazio.
  - É preciso ter quem assina configurado em Empresa › Documentos.
  - Sem isso, o portal mostra "Recibo indisponível".
- **Boletim e frequência:** aparecem nas matrículas ativas, iniciadas ou concluídas, desde que o ano
  letivo já tenha começado.
- **Guia do aluno, contrato e documentos do kit:** usam o mesmo conteúdo da secretaria. O contrato sai
  com a anotação "Portal da família".

## Atualização de contato

1. A família envia o novo celular e/ou e-mail em "Meus dados".
   - O pedido fica pendente na tabela `contact_update_requests`.
   - Cada família tem no máximo um pedido em aberto: um envio novo substitui o anterior.
2. Em **Cadastros › Clientes**, a secretaria acompanha os pedidos:
   - o menu mostra quantos pedidos estão pendentes;
   - o filtro "Contato novo enviado pelo portal" lista essas famílias.
3. Na linha do cliente ou na edição do cadastro, as ações **Aplicar contato do portal** e **Descartar**
   resolvem o pedido.
   - Ao aplicar, o cadastro é atualizado.
   - Se o cliente já existe no Asaas, o cadastro de lá também é reenviado.

## Eventos com contribuição

Cadastro em **Financeiro › Eventos e contribuições**. O evento tem turmas, data, valor por aluno e prazo.

- **Na agenda.** Enquanto está "Ativo", o evento aparece na agenda das turmas escolhidas, na data do evento (ou no prazo, se não tiver data). Encerrado ou cancelado, some do portal.
- **Um pagamento por aluno.** Irmãos não somam: cada filho tem a sua fatura (tipo "evento", ligada à matrícula). A fatura só é criada quando a família clica em "Contribuir com PIX"; clicar de novo reaproveita a mesma cobrança. O PIX usa a mesma janela com confirmação automática das mensalidades.
- **Opcional.** A rotina `events:cancel-expired` roda todo dia às 01:00 e cancela, aqui e no Asaas, as contribuições não pagas cujo prazo passou. Assim nada vira dívida nem aparece como vencido. Depois do prazo a família não gera mais cobrança.
- **Lista de quem pagou.** Na lista de eventos, clique no evento (ou em "Participação"). A página mostra cada aluno elegível com a turma, o responsável e o telefone, a situação ("Pago", "Aguardando pagamento", "Não iniciou") e a data do pagamento. O topo traz quantos contribuíram e o total arrecadado. Dá para filtrar por situação e por turma.
- **Recebido na secretaria.** "Registrar contribuição" dá baixa em dinheiro, PIX direto ou transferência, inclusive depois do prazo. Se a família já tinha gerado o PIX, a cobrança é baixada no Asaas.
- Com contribuições geradas, o evento não pode ser excluído: encerre ou cancele.

## O que não existe mais

- A cobrança única de eventos por família (valores dos irmãos somados) foi substituída pelo pagamento por aluno.
- O `EventService` ficou só com o necessário para o webhook dar baixa em cobranças antigas com referência `EVENT-{evento}-{cliente}`.

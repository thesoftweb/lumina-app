# Acesso do professor

O professor usa o mesmo painel da secretaria (`/admin`), com o menu "Sala de aula": chamada, notas,
diário de classe, planos de aula, boletins e aniversariantes. Só vê as turmas dele.

## Cadastro (secretaria ou admin)

Em **Cadastros › Professores › Novo**:

1. Preencha nome e **e-mail**. O e-mail é o login do professor.
2. Deixe ligado **"Dar acesso ao painel"**. Ao salvar, o sistema cria o acesso e mostra uma **senha provisória**
   uma única vez. Repasse ao professor.
3. Em **"Turmas (professor regente)"**, marque as turmas do professor.
   - O regente faz a chamada e o diário e lança as notas de **todas as disciplinas** da turma.
   - **"Disciplinas específicas"** é só para professor especialista (ex.: Inglês, Educação Física). A disciplina
     atribuída a ele sai do regente daquela turma.

No primeiro acesso com a senha provisória, o painel pede para o professor criar a senha dele antes de liberar as
outras telas.

Na lista de professores:

- **Turmas no ano atual** mostra as turmas de cada um; o filtro "Sem turma no ano atual" mostra quem ainda não
  consegue trabalhar.
- **Acesso ao painel**: Ativo, Senha provisória, Bloqueado ou Sem acesso.
- Menu **Acesso** (na linha, na visualização e na edição):
  - **Dar acesso**: para professor cadastrado sem acesso.
  - **Gerar nova senha**: a senha atual deixa de funcionar; a nova é provisória.
  - **Bloquear acesso** / **Liberar acesso**: para quem sai da escola. Notas, chamadas e diários continuam no
    sistema.

Mudar o e-mail no cadastro (ou o professor mudar em "Meu perfil") muda o login.

## Esqueci minha senha

A tela de login tem o link **"Esqueceu a senha?"**, que envia um link de redefinição por e-mail. Só funciona com o
e-mail configurado no servidor. Com a Resend, por SMTP (sem instalar pacote):

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.resend.com
MAIL_PORT=465
MAIL_USERNAME=resend
MAIL_PASSWORD=<chave de API da Resend>
MAIL_FROM_ADDRESS="nao-responda@<domínio verificado na Resend>"
MAIL_FROM_NAME="Nome da escola"
```

O domínio do remetente precisa estar verificado na Resend. Sem e-mail configurado, a secretaria usa **"Gerar nova
senha"**.

Qualquer usuário troca a própria senha pelo menu do usuário (canto superior direito) › **Trocar senha**.

## Ano letivo

Chamada, notas, diário, planos, alunos e aniversariantes mostram só as turmas do ano marcado como **padrão** em
Configurações › Ano letivo (e turmas sem ano). Quando a secretaria marca o ano seguinte como padrão, a troca é
automática. **Boletins** continuam mostrando também as turmas dos anos anteriores.

## Regras da chamada

- Não aceita data futura nem anterior ao início do ano letivo da turma.
- Data dentro de um bimestre **fechado**: a chamada aparece só para consulta. A secretaria e o admin continuam
  podendo corrigir.
- Professor de uma turma só: a tela já abre nela.

## Onde está no código

- Turmas e disciplinas do professor: `App\Support\TeacherPanel` (escopos `Classroom::taughtBy()` e
  `Classroom::current()`).
- Acesso: `App\Services\Teachers\TeacherAccess` e `App\Filament\Resources\Teachers\Actions\TeacherAccessActions`.
- Troca obrigatória de senha: `App\Filament\Pages\ChangePassword` e `App\Http\Middleware\EnsurePasswordIsChanged`.
- Regras da chamada: `App\Support\AttendanceRules`.
- Testes: `tests/Feature/TeacherAccessTest.php`.

## Próximas melhorias (registradas, ainda não feitas)

A escola tem hoje só Educação Infantil e Fundamental I, com professores regentes polivalentes. Por isso a chamada é
por dia, não por aula. Se um dia houver Fundamental II (um professor por disciplina), rever a chamada por aula e as
pendências por disciplina.

1. **Painel de pendências do professor.** Ao entrar, o professor vê o que falta: chamada de hoje não feita, notas do
   bimestre sem lançar, diário atrasado e prazo de fechamento do bimestre chegando.
2. **Professor publica comunicados.** Comunicado para a própria turma, que aparece na agenda do portal da família.
   Opcional: a secretaria aprova antes de publicar.
3. **Tarefas de casa no portal.** O professor registra a tarefa (turma, disciplina, descrição e data de entrega), e
   os pais veem no portal.
4. **Ficha da turma com alertas.** Alunos com muitas faltas (perto do limite de frequência), notas abaixo da média,
   aniversário na semana e observações importantes (alergia, quem pode buscar).

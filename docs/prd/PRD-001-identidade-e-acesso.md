# PRD-001 — Contas, usuários e permissões

Módulos: `IdentityAccess`, `Clinics`. Sigla: `RN-IAM`.

> **Decisões do dono do produto**
> - **D-002 (2026-12-09):** não existe "admin" na plataforma. Nenhum usuário da aplicação das clínicas tem poder fora da própria conta. A gestão das contas é feita num **backoffice separado** ([PRD-008](PRD-008-backoffice.md)).
> - **D-004 (2026-12-09):** as permissões existem e são verificadas no servidor, mas **por padrão todo usuário tem todas**. Quem quiser restringir faz isso por usuário: o **titular da conta** e os **dentistas** podem alterar as permissões dos outros usuários.
> - **D-047 (2026-12-10):** um login vale para uma só clínica e não há filiais na v1. 2FA opcional por usuário. Só o titular altera as permissões e o tipo de um Profissional. Colaborador sem `plans.change_responsible` segue sem criar plano.
> - **D-055 a D-057 (2026-12-15):** recuperação de senha por e-mail (RN-IAM-035); detalhes da remoção de usuário (RN-IAM-036).
> - **D-059 (2026-12-15):** sem 2FA para usuários das clínicas na v1. Vale a D-028; a parte de 2FA da D-047 e da D-055 sai. As RN-IAM-032 a 034 e o CA-IAM-009 ficam **fora da v1**.
> - **D-005 (2026-12-09):** a conta nasce pelo cadastro no site (com escolha de plano de assinatura) ou pelo backoffice, e **só fica ativa após aprovação no backoffice** ([PRD-009](PRD-009-assinaturas.md)).

## 1. Como funciona hoje (legado)

- A clínica é a tabela `dealers`; não há tela para criá-la.
- Usuário pertence a uma clínica e tem um **tipo**: `1` Usuário do sistema (recepção), `2` Dentista, `9` Admin.
- Dentista tem cor de agenda (6 opções).
- Login por e-mail e senha, reCAPTCHA fora do ambiente local, limite de tentativas padrão do Laravel, sessão de 240 min, recuperação de senha por e-mail.
- **Papéis** marcados um a um por usuário na tela de edição:

| Papel no legado | Descrição | Verificado? |
|---|---|---|
| `admin` | admin | Não |
| `show_plan` / `create_plan` | Ver / criar plano | Não |
| `update_plan` | Editar plano (de qualquer responsável) | Sim |
| `delete_plan` | Excluir plano (de qualquer responsável) | Só esconde o botão |
| `update_payments_plan` | Alterar pagamentos do plano | Não (função retorna sempre `true`) |
| `can_change_responsible_plan` | Trocar o responsável do plano | Sim |
| `show_user` / `create_user` / `edit_user` / `delete_user` | Gestão de usuários | Não |

## 2. Regras de negócio

### 2.1 Conta (clínica)

| ID | Regra | Status |
|---|---|---|
| RN-IAM-001 | Cada conta (clínica) é isolada: todo acesso a dado de negócio é filtrado pela conta do usuário, na persistência e também no banco (defesa em profundidade). Recurso de outra conta responde "não encontrado". | Corrigida (S-02) |
| RN-IAM-002 | A conta tem: tipo de contratante (PJ ou PF), razão social (PJ) ou nome completo (PF), nome fantasia, CNPJ (PJ) ou CPF (PF), inscrição municipal (obrigatória só para PJ), telefone comercial, endereço fiscal, endereço comercial, e-mail para nota (RN-ASS-026), fuso horário (padrão `America/Sao_Paulo`) e logotipo. O nome fantasia e o endereço comercial aparecem na aplicação e nos documentos aos pacientes; a cidade/UF do endereço comercial define os feriados estaduais e municipais da agenda (RN-ASS-029). | Nova (D-011, D-012, D-013) |
| RN-IAM-003 | A conta nasce de duas formas: (a) **cadastro no site**, em que o cliente escolhe um plano de assinatura e informa os dados da clínica e do titular; (b) **criação pelo backoffice**. No site, o cadastro é um **pedido** pendente, e a conta só nasce quando ele é aprovado; pelo backoffice, ela já nasce aprovada (PRD-009, RN-ASS-020, 025 e 031). | Nova (D-005) + Ajustada (D-094) |
| RN-IAM-004 | Na **aprovação** da conta são copiados os dados iniciais padrão: tabela "Particular", grupos e procedimentos, modelos de evolução, grupos de exame, modelos de receita. | Nova |
| RN-IAM-005 | Conta **ativa** (em teste ou paga) permite login normalmente. Conta **inadimplente** permite login, mas só para a tela de inadimplência (RN-ASS-062). Conta pendente, recusada, suspensa ou encerrada não permite login: mostra a situação e como falar com o suporte, sem revelar dados. Os dados são sempre preservados. | Nova (D-008) |
| RN-IAM-006 | Não existe usuário com acesso a mais de uma conta "por ser admin", nem login "mestre". Operadores do backoffice **não** têm login na aplicação das clínicas. | Nova (D-002) |
| RN-IAM-007 | Só o **titular** edita os dados da clínica (nome fantasia, endereço comercial, telefone, logotipo, fuso). | Nova (D-044, D-055) |

### 2.2 Usuários

| ID | Regra | Status |
|---|---|---|
| RN-IAM-010 | O titular é criado junto com a conta. Os demais usuários entram por **convite** do titular ou de quem tem `users.create` (e-mail com link de uso único, válido por 72 h). Não há auto-registro de usuário avulso. Se o e-mail não sair, o convite vale e a tela pede para reenviar (RN-NOT-006). | Corrigida (S-07) |
| RN-IAM-011 | E-mail único na plataforma, sem diferenciar maiúsculas. | Mantida |
| RN-IAM-012 | Senha com no mínimo 8 caracteres, confirmada, fora de listas de senhas vazadas comuns. | Mantida + Nova |
| RN-IAM-013 | O **tipo** do usuário diz o que ele *é*: **Profissional** (dentista: tem agenda, pode ser responsável por plano, emite documentos clínicos e pode gerir permissões) ou **Colaborador** (recepção, financeiro etc.). O tipo Admin deixa de existir. | Corrigida (D-002) |
| RN-IAM-014 | Cada conta tem exatamente um **titular** (o "admin da conta"): o usuário criado com a conta. O titular tem **todas** as permissões, sempre; não pode ser removido nem ter permissões retiradas por ninguém. A troca de titular é feita pelo backoffice. | Nova |
| RN-IAM-015 | Remover um usuário desativa o acesso imediatamente (encerra sessões) e mantém o nome dele em tudo o que registrou. | Mantida + Corrigida |
| RN-IAM-016 | Profissional tem cor de agenda (6 opções do legado) e CRO/UF, exigido para emitir receita e atestado. | Mantida + Nova |
| RN-IAM-017 | Login bloqueado temporariamente após 5 tentativas erradas em 1 minuto por e-mail+IP; captcha após falhas, por desafio servido pela própria aplicação (sem script de terceiros). | Mantida + Corrigida (D-032) |
| RN-IAM-018 | Sessão expira após 4 horas de inatividade. Troca de senha encerra as outras sessões do usuário. | Mantida + Nova |
| RN-IAM-019 | Um usuário pertence a uma única conta. Quem atende em duas clínicas tem dois usuários, com e-mails diferentes. Login para várias clínicas fica no roadmap. | Mantida (D-027, D-047) |
| RN-IAM-031 | Na v1, o usuário não troca o próprio e-mail: em "Minha conta" ele é só leitura. | Nova (D-044, D-055) |
| RN-IAM-032 | **2FA opcional**: cada usuário pode ativar, em "Minha conta", a verificação em duas etapas por TOTP (app autenticador, código de 6 dígitos, janela de 30 s). A ativação só se conclui com um código válido. Com o 2FA ativo, o login pede o código depois da senha. | **Fora da v1** (D-059) |
| RN-IAM-033 | Ao ativar o 2FA, o usuário recebe **10 códigos de recuperação** de uso único, mostrados uma só vez; o sistema guarda só o hash. No login, um código de recuperação substitui o do aplicativo. | **Fora da v1** (D-059) |
| RN-IAM-034 | Perda do autenticador: o **titular** redefine o 2FA de um usuário da conta, e no próximo login o usuário cadastra um novo autenticador. O 2FA do titular só é redefinido pelo backoffice. Toda redefinição fica na auditoria. | **Fora da v1** (D-059) |
| RN-IAM-035 | **Recuperação de senha por e-mail**: o pedido envia um link de uso único, válido por 60 min (só o hash do token fica no banco). A resposta é a mesma exista ou não o e-mail. Pedidos limitados por e-mail e por IP. Um pedido novo invalida o link anterior. Definir a senha nova encerra **todas** as sessões do usuário. Conta não ativa recebe o link, mas o login continua barrado (RN-IAM-005). Se o e-mail não sair, a resposta é a mesma (RN-NOT-006). | Nova (D-056) |
| RN-IAM-036 | **Remover usuário** (detalhe da RN-IAM-015): exige `users.delete`; um Profissional só é removido pelo titular; o titular nunca é removido (RN-IAM-014); ninguém remove a si mesmo. Remover é desativar: o e-mail continua reservado (RN-IAM-011) e o titular pode reativar o usuário, que volta com as permissões que tinha. Convite ainda não aceito não se remove: cancela-se, e o link deixa de valer. Remoção, reativação e cancelamento ficam na auditoria. | Nova (D-057) |

### 2.3 Permissões

**Modelo.** Uma *permissão* é uma chave estável `<área>.<ação>`, declarada pelo próprio sistema (cada módulo declara as suas). Todas são verificadas no servidor. **Por padrão, todo usuário tem todas as permissões** (D-004). Restringir é opcional e feito por usuário: desmarca-se o que ele não pode fazer.

**Catálogo de permissões** (todas concedidas por padrão):

| Área | Permissão | Permite | Papel no legado |
|---|---|---|---|
| Pacientes | `patients.manage` | Cadastrar e editar pacientes | — |
| | `patients.delete` | Excluir pacientes | — |
| Agenda | `schedule.manage` | Agendar, remarcar, mudar status e observação em qualquer agenda | — |
| | `schedule.configure` | Grade de horários, bloqueios e feriados da clínica | — |
| Prontuário | `clinical.view` | Ver evoluções, anamnese, exames, receitas e atestados | — |
| | `clinical.write` | Registrar e corrigir evoluções, anamnese e exames | — |
| | `clinical.documents` | Emitir receitas e atestados (também exige ser Profissional com CRO) | — |
| Planos | `plans.view` | Ver planos e parcelas | `show_plan` |
| | `plans.create` | Criar plano/orçamento | `create_plan` |
| | `plans.edit_any` | Editar plano de **qualquer** responsável | `update_plan` |
| | `plans.delete_any` | Excluir/cancelar plano de **qualquer** responsável | `delete_plan` |
| | `plans.change_responsible` | Escolher ou trocar o profissional responsável | `can_change_responsible_plan` |
| Financeiro | `payments.manage` | Registrar, alterar e estornar pagamentos | `update_payments_plan` |
| | `reports.financial` | Indicadores financeiros do painel e relatórios de inadimplentes e de recebimentos, da clínica inteira (RN-REL-003) | — |
| Relatórios | `reports.view` | Relatórios de pacientes (aniversariantes, retorno, atendidos) | — |
| Catálogos | `catalog.manage` | Procedimentos, grupos, tabelas de preço, modelos de evolução/receita, exames | — |
| Usuários | `users.view` | Ver usuários da conta | `show_user` |
| | `users.create` | Convidar usuários | `create_user` |
| | `users.edit` | Editar dados de usuários (nome, cor, CRO) | `edit_user` |
| | `users.delete` | Remover usuários | `delete_user` |

O papel `admin` do legado não vira permissão: o titular (RN-IAM-014) cumpre esse papel.

**Quem pode alterar permissões.** Gerir permissões **não** é uma permissão do catálogo (senão, como todos têm tudo, qualquer pessoa poderia mudá-las). É uma prerrogativa do **titular** e dos usuários do tipo **Profissional** (D-004).

| ID | Regra | Status |
|---|---|---|
| RN-IAM-020 | Toda ação protegida é autorizada **no servidor, dentro do caso de uso**. Esconder botão na tela é só conforto visual. Sem permissão → erro `FORBIDDEN` (403) informando a permissão que falta. | Corrigida (S-08) |
| RN-IAM-021 | Todo usuário novo recebe **todas** as permissões do catálogo. Uma permissão criada no futuro também nasce concedida a todos os usuários existentes, a menos que a sua introdução diga o contrário (decisão registrada em ADR). | Nova (D-004) |
| RN-IAM-022 | As permissões de um **Colaborador** são alteradas pelo **titular** e pelos usuários **Profissional**. As de um **Profissional**, só pelo **titular** (conceder ou retirar). | Nova (D-004, D-031, D-047) |
| RN-IAM-023 | Ninguém altera as próprias permissões, e ninguém altera as permissões do titular. | Nova |
| RN-IAM-024 | Só o titular e Profissionais mudam o **tipo** de um Colaborador para Profissional, já que o tipo dá a prerrogativa de gerir permissões. Mudar um Profissional para Colaborador, só o titular (senão um Profissional rebaixaria outro para restringi-lo, contornando a RN-IAM-022). | Nova (D-031, D-047) |
| RN-IAM-025 | O **responsável** pelo plano pode editá-lo e excluí-lo/cancelá-lo mesmo sem `plans.edit_any`/`plans.delete_any`, desde que tenha `plans.view`. | Mantida (`canEditPlans`, `canDeletePlan`) |
| RN-IAM-026 | Quem cria plano sem `plans.change_responsible`: se for Profissional, fica como responsável; se for Colaborador, a criação é recusada. Como todo usuário nasce com todas as permissões (RN-IAM-021), a recepção normalmente tem a permissão e escolhe o responsável. | Mantida + Corrigida (D-030, D-047; revisada antes do TreatmentPlans e mantida, D-087) |
| RN-IAM-027 | Permissões são lidas a cada requisição: a mudança vale na hora, sem novo login. | Corrigida (S-09) |
| RN-IAM-028 | Toda concessão e remoção de permissão fica na auditoria (quem, para quem, qual permissão, quando). | Nova |
| RN-IAM-029 | A interface mostra e esconde ações conforme as permissões do usuário, lidas de `GET /me/permissions`. A tela de usuário mostra as permissões agrupadas por área, com "marcar/desmarcar todas" por área. | Nova |
| RN-IAM-030 | Uma permissão, uma vez publicada, não muda de significado; se precisar mudar, cria-se outra chave e migra-se a concessão. | Nova |

### 2.4 Como o modelo evolui (fora da v1)

Toda checagem passa por um único ponto (`Authorizer::check(usuário, permissão, recurso?)`), então estes passos não mudam os casos de uso:

1. **Perfis reutilizáveis**: conjuntos nomeados de permissões (ex.: "Recepção", "Financeiro") aplicados a vários usuários.
2. **Escopo**: a mesma permissão valendo para "só o que é meu" ou "tudo da conta" (ex.: ver só os próprios planos).
3. **Padrão configurável por conta**: a conta escolhe se usuários novos começam com tudo ou com um perfil.
4. **Unidades/filiais**: fora da v1 (D-029, D-047). Na v1, cada conta é uma unidade; filial é outra conta, sem compartilhar pacientes.

## 3. Critérios de aceite

- CA-IAM-001: um usuário da conta A que chama qualquer endpoint com ID de recurso da conta B recebe 404, em **todos** os endpoints (teste gerado a partir da lista de rotas).
- CA-IAM-002: um usuário recém-convidado consegue executar todas as ações do catálogo.
- CA-IAM-003: depois que um Profissional desmarca `plans.delete_any` de uma recepcionista, a próxima tentativa dela de excluir plano de outro responsável recebe 403 com `missing_permission = plans.delete_any`, sem novo login.
- CA-IAM-004: um Colaborador que tenta alterar permissões de outro usuário recebe `PERMISSION_MANAGEMENT_NOT_ALLOWED`.
- CA-IAM-005: a tentativa de alterar as próprias permissões ou as do titular falha com `PERMISSION_CHANGE_NOT_ALLOWED`.
- CA-IAM-006: em conta suspensa ou encerrada, o login responde `ACCOUNT_NOT_ACTIVE` com a situação, para todos os usuários, inclusive o titular.
- CA-IAM-007: não há rota pública de registro de usuário avulso.
- CA-IAM-008: um Profissional que tenta alterar as permissões de outro Profissional, ou mudá-lo para Colaborador, recebe `PERMISSION_MANAGEMENT_NOT_ALLOWED`; o titular consegue.
- CA-IAM-009 (**fora da v1**, D-059): com 2FA ativo, senha certa e código errado não abrem sessão; um código de recuperação funciona uma única vez.

## 4. Questões em aberto

Todas respondidas:

- ~~Q-IAM-02~~: D-027 e D-047. Um login, uma conta, na v1 (RN-IAM-019).
- ~~Q-IAM-04~~: D-059. Sem 2FA para usuários das clínicas na v1 (vale a D-028). As RN-IAM-032 a 034 ficam para depois da v1, reaproveitando o TOTP do backoffice.
- ~~Q-IAM-05~~: D-029 e D-047. Sem filiais na v1 (§2.4).
- ~~Q-IAM-06~~: D-030 e D-047. Mantida a RN-IAM-026; revisar no módulo TreatmentPlans.
- ~~Q-IAM-07~~: D-031 e D-047. Só o titular mexe em Profissionais (RN-IAM-022, 024).
- Recuperação de senha por e-mail (sem questão numerada): D-056, RN-IAM-035.
- Detalhes da remoção de usuário: D-057, RN-IAM-036.

# Problemas conhecidos do legado

Lista do que está errado no legado e que **não deve ser reproduzido** no novo sistema. Cada item aponta para a regra (RN) que o corrige.

> **Decisão (2026-12-09):** todos os itens desta lista são corrigidos na nova versão, cada um com teste Pest. O mapa item → regra → teste está em [plano de correções e testes](../qualidade/plano-de-correcoes-e-testes.md).

Severidade: 🔴 crítico (vazamento de dados, segurança ou perda de dados) · 🟠 alto (comportamento errado visível) · 🟡 médio (inconsistência, dívida).

## 1. Segurança e privacidade

| # | Sev. | Problema | Onde | Correção |
|---|---|---|---|---|
| S-01 | 🔴 | **Ao reportar qualquer exceção, o handler faz `Auth::loginUsingId(1)`**, autenticando a sessão atual como o usuário 1 (admin "Sistema"). Em produção, qualquer erro promove o visitante a admin. | `app/Exceptions/Handler.php::sendEmail` | Observabilidade via Sentry; nunca mexer na sessão ao reportar erro |
| S-02 | 🔴 | **Vazamento entre clínicas** (consultas sem filtro de `dealer_id`): busca de pacientes (`orWhere` derruba o filtro), autocomplete de paciente (`/customer/fetch`), busca/filtro de procedimentos e exames, lista de grupos, `Healthinsurance::all()`, atendimentos do dia no painel, pagamento de parcela por ID sem checar plano/clínica. | `CustomerController@index/fetch`, `ProcedureController@index`, `ExamController@index`, `HomeController`, `PlanController@payment` | RN-IAM-001 (isolamento por tenant obrigatório no repositório + RLS) |
| S-03 | 🔴 | **SQL injection**: valores do request concatenados em SQL (`responsible_id`, `filter_type`, `month_return`, busca de planos, busca na agenda). | `ReportService`, `PlanService::listPlans`, `ScheduleController@hours` | Query Builder com bindings; testes de arquitetura proibindo SQL bruto com interpolação |
| S-04 | 🔴 | **Arquivos de exame (dado de saúde) em `public/`**, acessíveis a qualquer pessoa que tenha a URL, com nome previsível (`{idExame}_{timestamp}{rand}`). | `CustomerExamController@upload` | RN-PRO-030 (armazenamento privado, URL assinada temporária) |
| S-05 | 🔴 | **Segredo do token de anamnese fixo no código** (`'my-key-0099441'`), gerado dentro da view Blade. Segredo do reCAPTCHA também fixo no código. Chave AWS no `.env`. | `customer/anamnesis.blade.php`, `CustomerController`, `Rules/Captcha.php` | Segredos só em variáveis de ambiente / cofre; token opaco de uso único (RN-PRO-016) |
| S-06 | 🟠 | Exclusões por **GET** (sem proteção CSRF): pacientes, planos, agendamentos, usuários, evoluções, exames, receitas. | `routes/web.php` | API REST com `DELETE` |
| S-07 | 🟠 | Rota pública de **auto-registro** (`Auth::routes()`) cria usuário sem clínica e sem tipo. | `RegisterController` | Usuário só entra por convite (RN-IAM-010); conta só é criada pelo backoffice (RN-BKO-020) |
| S-08 | 🟠 | Permissões de plano não verificadas no servidor: exclusão de plano não chama `canDeletePlan`; `canEditPlanOrPayments` retorna sempre `true`. Os demais papéis (`create_user`, `show_plan`…) existem mas não são checados. | `PlanController@destroy`, `PlanService` | RN-IAM-020 a RN-IAM-027 (permissões da v1 aplicadas no caso de uso) |
| S-11 | 🟠 | Existe um superusuário de plataforma dentro da aplicação: tipo `9` (admin) e usuário "Sistema" criado por migration com e-mail pessoal. | `User`, migration `add_user` | RN-IAM-006 (sem admin na plataforma) e PRD-008 (backoffice separado) |
| S-09 | 🟡 | Papéis do usuário guardados em sessão: mudanças só valem após novo login. | `UserService::getRolesUser` | Autorização lida a cada requisição |
| S-10 | 🟡 | E-mails de erro com todo o input da requisição (inclui dados de saúde) enviados para e-mail pessoal. | `Handler::sendEmail` | Sentry com scrubbing de dados sensíveis |

## 2. Perda ou corrupção de dados

| # | Sev. | Problema | Onde | Correção |
|---|---|---|---|---|
| D-01 | 🔴 | **Editar um plano apaga todas as parcelas e recria**, perdendo datas reais de pagamento, quem registrou e o histórico. | `PlanController@update` | RN-PLA-030, RN-FIN-001 (plano e financeiro separados; parcelas nunca recriadas) |
| D-02 | 🔴 | **Anamnese sobrescrita** a cada salvamento, sem histórico. O prontuário perde o que o paciente declarou antes. | `CustomerController@anamnesis` | RN-PRO-012 (versão por preenchimento) |
| D-03 | 🟠 | Evoluções (prontuário) editáveis e apagáveis por qualquer usuário, sem trilha. | `EvolutionController` | RN-PRO-004/005 |
| D-04 | 🟠 | Dinheiro em `float`: arredondamentos em soma de parcelas; diferença de centavos gera "parcela de diferença" indevida. | `installments`, `plans` | Centavos em `bigint` (`Money`) |
| D-05 | 🟠 | Regra de horário final ambígua: para agendamentos com `id > 702` o fim é exclusivo; para os anteriores, inclusivo (hack no código e na view). | `ScheduleController@hours`, `schedule/index.blade.php` | RN-AGE-004 + normalização na migração de dados |
| D-06 | 🟡 | `schedule.type` em `varchar`, `status` sem restrição, IDs de convênio fixos (1 = Particular, 2 = Convênio) no código. | várias | Enums com `CHECK`; Particular como conceito, não como ID |
| D-07 | 🟡 | `customers.age` digitada à mão, divergindo da data de nascimento. | `customers` | Idade calculada (RN-PAC-006) |
| D-08 | 🟡 | Ao excluir um plano, as parcelas continuam ativas. | `PlanController@destroy` | RN-PLA-040 |

## 3. Bugs funcionais

| # | Sev. | Problema | Onde | Correção |
|---|---|---|---|---|
| B-01 | 🟠 | **Anamnese online não salva**: a rota pública usa `Auth::user()->dealer_id`, que é nulo sem login. | `CustomerController@saveanamnesistoken` | RN-PRO-016/017 |
| B-02 | 🟠 | Bloqueio de horário é só visual: clicar na célula bloqueada abre o formulário e o servidor aceita o agendamento. | `_item_schedule.blade.php`, `ScheduleService::create` | RN-AGE-020 |
| B-03 | 🟠 | Sem verificação de conflito no servidor: dois agendamentos no mesmo horário do mesmo profissional são aceitos (o navegador só desabilita opções). | `ScheduleService::create`, `reschedule` | RN-AGE-010 |
| B-04 | 🟠 | Remarcar não verifica conflito, bloqueio, nem se o agendamento está cancelado. | `ScheduleController@reschedule` | RN-AGE-013 |
| B-05 | 🟠 | No cadastro do plano, a data de pagamento informada é ignorada (lê a chave do array errado) e o flag de nota fiscal não é salvo no registro de pagamento. | `PlanController@store`, `@payment` | RN-FIN-010/012 |
| B-06 | 🟠 | Relatório "pacientes para retorno" lista pacientes que tiveram *alguma* consulta antiga, mesmo que tenham voltado depois. | `ReportService::returns` | RN-REL-022 |
| B-07 | 🟡 | Painel: "atendimentos que faltaram hoje" fixo em 0; "pacientes para retorno" com `dealer_id = 1` fixo. | `HomeController`, `home.blade.php` | RN-REL-001 |
| B-08 | 🟡 | `myaccount` busca usuário por `dealer_id = Auth::id()`. | `UserController@myaccount` | — |
| B-09 | 🟡 | Busca da agenda faz `JOIN` em usuários com `LIKE '%termo%'` mesmo sem termo; filtro por nome de profissional e de paciente misturados. | `ScheduleService::getAll` | RN-AGE-031 |
| B-10 | 🟡 | Valor do plano: o servidor subtrai itens "DESCONTO" mesmo com valor ≤ 0; o JS só subtrai se valor > 0; `calc_qtd` no JS ignora desconto. Totais divergentes entre tela e banco. | `PlanController`, `plan_form.js` | RN-PLA-012 |
| B-11 | 🟡 | Feriados não pertencem a nenhuma clínica/cidade (municipais de uma cidade aparecem para todos) e só existem para 2024–2025. | `holidays` | RN-AGE-040 |
| B-12 | 🟡 | `Exam::examgroups()` aponta para `Healthinsurance`; `CustomerPrescription::responsible()` usa coluna inexistente `user_id`. | models | — |
| B-13 | 🟡 | Criar procedimento lista convênios da clínica 1 fixo. | `ProcedureController@create` | RN-CAT-010 |

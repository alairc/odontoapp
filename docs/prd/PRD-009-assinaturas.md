# PRD-009 — Planos de assinatura, cadastro, aprovação e cobrança

Módulo: `Subscriptions` (com `Clinics` e `IdentityAccess`). Sigla: `RN-ASS`.

> **Decisões do dono do produto (2026-12-09)**
> - **D-005:** os planos de assinatura são criados e confirmados **somente pelo backoffice**. No site, o cliente escolhe um plano e se cadastra, mas a conta só é ativada depois de um **aceite no backoffice**.
> - **D-006 (Q-ASS-01):** os planos se diferenciam por **número de dentistas**, **número de usuários** e **armazenamento para exames**.
> - **D-007 (Q-ASS-02):** a cobrança começa **manual**: o sistema gera as faturas, e o backoffice registra o pagamento. O gateway de pagamento fica atrás de uma porta, para entrar depois sem retrabalho.
> - **D-008 (Q-ASS-03):** **10 dias de carência** após o vencimento. Passado isso, quem acessa cai na **tela de inadimplência**, que lista as faturas em aberto.
> - **D-009 (Q-ASS-05):** **60 dias grátis** após a aprovação.

> **Atenção ao vocabulário:** "plano" aqui é o **plano de assinatura** do SaaS. Não confundir com **plano de tratamento** do paciente (PRD-006). No código: `SubscriptionPlan` × `TreatmentPlan`. "Fatura" (`Invoice`) é a cobrança da mensalidade à clínica. Não confundir com **parcela** (`Installment`) do paciente.

## 1. Fluxo

```
Site (público)              Backoffice                      Aplicação da clínica
──────────────              ──────────                      ────────────────────
Escolhe plano
Cadastra clínica + titular
Confirma e-mail ──────────▶ Pedido pendente
                            ├─ Recusa (motivo) ───────────▶ e-mail; sem acesso
                            └─ Aprova ────────────────────▶ Conta ativa, 60 dias grátis
                                                               │
                            Fatura gerada ◀────────────────────┘ (fim do teste e a cada ciclo)
                            Registra pagamento ───────────▶ Fatura paga
                                                            Fatura vencida:
                                                              dias 1–10  → aviso no topo (carência)
                                                              dia 11+    → tela de inadimplência
                            Registra pagamento ───────────▶ acesso liberado na hora
```

## 2. Planos de assinatura (catálogo)

| ID | Regra | Status |
|---|---|---|
| RN-ASS-001 | Planos de assinatura são criados, editados e desativados **só no backoffice**. | Nova (D-005) |
| RN-ASS-002 | Um plano tem: nome, descrição, preço em centavos, periodicidade (mensal ou anual), limites (RN-ASS-004), se aparece no site e se está ativo. | Nova |
| RN-ASS-003 | O site mostra só planos **ativos e visíveis**, ordenados por preço, com os limites de cada um. Planos ativos e não visíveis servem para condições negociadas, atribuídas pelo backoffice. | Nova |
| RN-ASS-004 | Os limites de um plano são: **número de dentistas** (usuários do tipo Profissional ativos), **número de usuários** (todos os usuários ativos, incluindo o titular e os dentistas) e **armazenamento para exames** (GB de arquivos de resultado de exame). Limite vazio = ilimitado. | Nova (D-006) |
| RN-ASS-005 | Alterar preço ou limites de um plano cria uma **nova versão**; as assinaturas existentes continuam na versão contratada até o backoffice migrá-las. | Nova |
| RN-ASS-006 | Plano com assinaturas não é excluído, só desativado (some do site e não aceita novos cadastros). | Nova |

### 2.1 Aplicação dos limites

| ID | Regra | Status |
|---|---|---|
| RN-ASS-007 | **Dentistas**: convidar um Profissional, ou mudar um Colaborador para Profissional, além do limite é recusado com `PLAN_LIMIT_REACHED` (`limit = professionals`). | Nova |
| RN-ASS-008 | **Usuários**: convidar usuário além do limite é recusado com `PLAN_LIMIT_REACHED` (`limit = users`). Convites pendentes contam no limite. | Nova |
| RN-ASS-009 | **Armazenamento**: um upload de resultado de exame que faria o total passar do limite é recusado com `PLAN_LIMIT_REACHED` (`limit = exam_storage`). O uso conta os arquivos ativos e os removidos ainda guardados pelo prazo legal. | Nova |
| RN-ASS-010 | Atingir um limite nunca apaga nem bloqueia nada que já existe: só impede o acréscimo. A mensagem sugere pedir troca de plano. | Nova |
| RN-ASS-011 | Quando um plano é trocado por um com limite menor que o uso atual, a troca é permitida, mas novos acréscimos ficam bloqueados até o uso voltar abaixo do limite. O backoffice vê o aviso antes de confirmar. | Nova |
| RN-ASS-012 | O titular vê na aplicação o uso de cada limite (ex.: "3 de 5 dentistas", "12,4 de 20 GB"), com aviso ao passar de 80%. | Nova |

## 3. Cadastro pelo site

| ID | Regra | Status |
|---|---|---|
| RN-ASS-020 | O cadastro pede: plano escolhido; dados da clínica (nome, CPF ou CNPJ, telefone, cidade/UF); dados do titular (nome, e-mail, celular, senha); aceite dos **Termos de Uso** e da **Política de Privacidade**, com a versão aceita registrada. | Nova |
| RN-ASS-021 | O e-mail do titular precisa ser confirmado (link de uso único, válido por 24 h) antes de o pedido ir para análise. | Nova |
| RN-ASS-022 | Não se aceita cadastro com CPF/CNPJ que já tenha conta pendente, ativa, inadimplente, suspensa ou encerrada, nem com e-mail de titular já usado. A mensagem é genérica ("não foi possível concluir; fale com o suporte"), para não revelar quem é cliente. | Nova |
| RN-ASS-023 | O formulário tem captcha e limite de tentativas por IP. | Nova |
| RN-ASS-024 | Ao concluir, o cliente vê "Cadastro recebido, em análise" e recebe e-mail com a mesma informação. Tentar logar antes da aprovação mostra "Sua conta está em análise". | Nova |
| RN-ASS-025 | O backoffice também pode criar uma conta já com plano escolhido; ela nasce aprovada por quem criou e o titular recebe convite para definir a senha. | Nova |

## 4. Aprovação no backoffice

| ID | Regra | Status |
|---|---|---|
| RN-ASS-030 | O backoffice lista os pedidos pendentes, do mais antigo para o mais novo, com os dados informados e alertas automáticos (documento inválido, e-mail de domínio descartável). | Nova |
| RN-ASS-031 | **Aprovar** exige escolher o plano final (o pedido ou outro). Aprovar ativa a conta, inicia o **período de teste**, copia os dados iniciais (RN-IAM-004) e envia e-mail de boas-vindas ao titular com a data de fim do teste. | Nova |
| RN-ASS-032 | **Recusar** exige motivo (interno) e envia ao titular uma mensagem padrão. Os dados do pedido recusado são apagados após 90 dias (LGPD), ficando só o registro da decisão. | Nova — prazo a confirmar (Q-ASS-04) |
| RN-ASS-033 | Pedido pendente há mais de 30 dias expira automaticamente (tratado como recusado sem motivo). | Nova — prazo a confirmar (Q-ASS-04) |
| RN-ASS-034 | Aprovação e recusa ficam na auditoria do backoffice (operador, IP, data, plano escolhido, motivo). | Nova |

## 5. Período de teste

| ID | Regra | Status |
|---|---|---|
| RN-ASS-040 | Toda conta aprovada ganha **60 dias grátis**, contados da data de aprovação. Durante o teste, valem todas as funcionalidades e os limites do plano escolhido. | Nova (D-009) |
| RN-ASS-041 | Cada CPF/CNPJ tem direito a um único período de teste, mesmo que a conta seja encerrada e reaberta. | Nova |
| RN-ASS-042 | A aplicação mostra ao titular os dias restantes de teste; avisos por e-mail 10 dias e 3 dias antes do fim. | Nova |
| RN-ASS-043 | O backoffice pode prorrogar o teste de uma conta, com motivo (ex.: negociação comercial). | Nova |
| RN-ASS-044 | A primeira fatura é gerada no fim do teste (RN-ASS-050). Não há cobrança durante o teste. | Nova |

## 6. Faturas e cobrança manual

| ID | Regra | Status |
|---|---|---|
| RN-ASS-050 | O sistema gera automaticamente uma **fatura** por ciclo: a primeira no dia seguinte ao fim do teste e as demais a cada mês (ou ano, no plano anual), no mesmo dia do ciclo. | Nova (D-007) |
| RN-ASS-051 | A fatura tem: número sequencial, conta, competência (período coberto), plano e versão, valor (preço da versão do plano, em centavos), data de emissão, vencimento (emissão + 5 dias) e situação: **aberta**, **paga** ou **cancelada**. | Nova — prazo de vencimento a confirmar (Q-ASS-08) |
| RN-ASS-052 | A fatura gerada é enviada por e-mail ao titular, com as **instruções de pagamento** (chave PIX, dados bancários ou link), cadastradas no backoffice como texto da plataforma. | Nova (D-007) |
| RN-ASS-053 | O backoffice **registra o pagamento** de uma fatura (data, forma, valor recebido, observação). Pagamento registrado libera a conta na hora, se ela estiver inadimplente. | Nova (D-007) |
| RN-ASS-054 | O backoffice pode **cancelar** uma fatura (motivo obrigatório) ou conceder **desconto** nela (motivo obrigatório); nunca apaga. Estorno de pagamento registrado também exige motivo. | Nova |
| RN-ASS-055 | A geração de faturas usa uma porta `BillingGateway`. Na v1, o adaptador é "manual" (gera a fatura e espera o registro do backoffice). Um gateway (PIX/boleto/cartão automático) entra depois, implementando a mesma porta e confirmando o pagamento por webhook. | Nova (D-007) |
| RN-ASS-056 | A geração de fatura é idempotente: rodar a rotina duas vezes no mesmo dia não gera fatura duplicada para o mesmo ciclo. | Nova |

## 7. Inadimplência

| ID | Regra | Status |
|---|---|---|
| RN-ASS-060 | Fatura aberta e vencida entra em **carência por 10 dias corridos** após o vencimento. Durante a carência, a aplicação funciona normalmente e mostra um **aviso no topo** ("Fatura vencida em dd/mm; regularize até dd/mm para evitar o bloqueio"). | Nova (D-008) |
| RN-ASS-061 | No **11º dia** após o vencimento ainda em aberto, a conta passa a **inadimplente** (automaticamente, pelo agendador, com base no `Clock` e no fuso da conta) e publica `SubscriptionBecameDelinquent` (V1). | Nova (D-008) |
| RN-ASS-062 | Em conta inadimplente, o login funciona, mas **qualquer acesso** cai na **tela de inadimplência**. Ela informa a situação, **lista as faturas em aberto** (número, competência, valor, vencimento, dias em atraso), mostra as instruções de pagamento e o contato do suporte. Nenhuma outra tela ou endpoint de negócio responde: a API devolve `ACCOUNT_DELINQUENT` (402). | Nova (D-008) |
| RN-ASS-063 | A lista de faturas e as instruções de pagamento na tela de inadimplência aparecem para o **titular** e para quem tem `reports.financial`. Os demais usuários veem só o aviso de que a conta está bloqueada por pendência financeira e que devem procurar o titular. | Nova — ver Q-ASS-07 |
| RN-ASS-064 | Na inadimplência, os dados da clínica ficam intactos. Os **links públicos de anamnese** já enviados aos pacientes continuam funcionando, para não prejudicar o paciente. | Nova |
| RN-ASS-065 | Ao registrar o pagamento de **todas** as faturas vencidas além da carência, a conta volta a **ativa** na hora, e o acesso é liberado na próxima requisição (`SubscriptionReactivated`). | Nova (D-008) |
| RN-ASS-066 | Uma conta inadimplente por muito tempo pode ser **encerrada** pelo backoffice. O prazo e o destino dos dados ainda precisam ser definidos. | **Em aberto** (Q-ASS-09, Q-BKO-03) |

## 8. Situações da assinatura

| De \ Para | Ativa (teste) | Ativa | Inadimplente | Suspensa | Encerrada | Recusada |
|---|---|---|---|---|---|---|
| **Pendente** | aprovação | — | — | — | — | recusa ou expiração |
| **Ativa (teste)** | — | fim do teste | — | backoffice | backoffice | — |
| **Ativa** | — | — | automático (RN-ASS-061) | backoffice | backoffice | — |
| **Inadimplente** | — | pagamento (RN-ASS-065) | — | backoffice | backoffice | — |
| **Suspensa** | — | backoffice | — | — | backoffice | — |

- **Inadimplente** é automática e é resolvida pelo pagamento. **Suspensa** é manual (backoffice, com motivo) e é resolvida só pelo backoffice.
- Login permitido: ativa (teste ou paga) normalmente; inadimplente só para a tela de inadimplência. Pendente, suspensa, encerrada e recusada não entram (RN-IAM-005).

## 9. Troca de plano

| ID | Regra | Status |
|---|---|---|
| RN-ASS-070 | A clínica pode **pedir** troca de plano pela aplicação (só o titular). A troca só vale após confirmação no backoffice. | Nova (D-005) |
| RN-ASS-071 | A troca confirmada vale a partir da **próxima fatura**; não há cobrança proporcional na v1. Os novos limites valem na hora da confirmação. | Nova — ver Q-ASS-10 |
| RN-ASS-072 | O titular vê plano atual, limites e uso, situação da assinatura, faturas (abertas e pagas) e histórico de pedidos de troca. | Nova |

## 10. Eventos de integração (V1)

`AccountSignupRequested`, `AccountApproved`, `AccountRejected`, `TrialEndingSoon`, `TrialEnded`, `InvoiceIssued`, `InvoicePaid`, `InvoiceCancelled`, `SubscriptionBecameDelinquent`, `SubscriptionReactivated`, `SubscriptionPlanChangeRequested`, `SubscriptionPlanChanged`, `SubscriptionSuspended`, `SubscriptionEnded`.

## 11. Critérios de aceite

- CA-ASS-001: um cadastro completo com e-mail confirmado aparece como pendente no backoffice; o titular não consegue logar (`ACCOUNT_NOT_ACTIVE`, situação `pending_approval`).
- CA-ASS-002: aprovação em 01/03 → teste até 30/04 (60 dias); a primeira fatura é emitida em 01/05 e vence em 06/05.
- CA-ASS-003: com a fatura vencida em 06/05 e o relógio em 16/05 (10º dia), a aplicação funciona e mostra o aviso; em 17/05 (11º dia), qualquer endpoint de negócio responde 402 `ACCOUNT_DELINQUENT` e a tela de inadimplência lista a fatura.
- CA-ASS-004: em conta inadimplente, o titular vê a lista de faturas; uma recepcionista sem `reports.financial` vê só o aviso.
- CA-ASS-005: o backoffice registra o pagamento → a próxima requisição de qualquer usuário da conta funciona normalmente.
- CA-ASS-006: o mesmo CNPJ não ganha segundo período de teste.
- CA-ASS-007: com limite de 2 dentistas, a tentativa de tornar Profissional um terceiro usuário falha com `PLAN_LIMIT_REACHED` / `professionals`; com 20 GB de limite e 19,9 GB usados, o upload de 200 MB falha com `exam_storage`.
- CA-ASS-008: rodar a geração de faturas duas vezes no mesmo dia gera uma única fatura por ciclo.
- CA-ASS-009: plano inativo ou invisível não aparece no site; cadastro forjado com o ID dele é recusado com `SUBSCRIPTION_PLAN_UNAVAILABLE`.
- CA-ASS-010: link de anamnese enviado antes da inadimplência continua funcionando durante ela.

## 12. Questões em aberto

- **Q-ASS-04**: Confirmar prazos de expiração do pedido pendente (30 dias) e de exclusão dos dados de pedido recusado (90 dias).
- **Q-ASS-06**: O cadastro precisa de dados para nota fiscal da mensalidade (razão social, inscrição municipal, endereço completo)?
- **Q-ASS-07**: Na tela de inadimplência, todos os usuários podem ver as faturas, ou só o titular (e quem tem `reports.financial`), como proposto?
- **Q-ASS-08**: Prazo de vencimento da fatura após a emissão (proposto: 5 dias).
- **Q-ASS-09**: Depois de quantos dias de inadimplência a conta pode ser encerrada? E os dados: exportação entregue à clínica e guarda pelo prazo legal?
- **Q-ASS-10**: Na troca de plano no meio do ciclo, cobrar a diferença proporcional, ou só a partir da próxima fatura (proposto)?
- **Q-ASS-11**: Durante o teste, a clínica pode pedir troca de plano livremente?

# PRD-009 — Planos de assinatura, cadastro, aprovação e cobrança

Módulo: `Subscriptions` (com `Clinics` e `IdentityAccess`). Sigla: `RN-ASS`.

> **Decisões do dono do produto (2026-12-09)**
> - **D-005:** os planos de assinatura são criados e confirmados **somente pelo backoffice**. No site, o cliente escolhe um plano e se cadastra, mas a conta só é ativada depois de um **aceite no backoffice**.
> - **D-006 (Q-ASS-01):** os planos se diferenciam por **número de dentistas**, **número de usuários** e **armazenamento para exames**.
> - **D-007 (Q-ASS-02):** a cobrança começa **manual**: o sistema gera as faturas, e o backoffice registra o pagamento. O gateway de pagamento fica atrás de uma porta, para entrar depois sem retrabalho.
> - **D-008 (Q-ASS-03):** **10 dias de carência** após o vencimento. Passado isso, quem acessa cai na **tela de inadimplência**, que lista as faturas em aberto.
> - **D-009 (Q-ASS-05):** **60 dias grátis** após a aprovação.
> - **D-010 (Q-ASS-09):** encerrar uma conta inadimplente é sempre **decisão manual do backoffice**; não há encerramento automático.
> - **D-011 (Q-ASS-06):** o cadastro exige os **dados fiscais da clínica** para a nota fiscal da mensalidade: razão social, CNPJ e inscrição municipal.
> - **D-012:** o cadastro também exige **nome fantasia**, **telefone** e **endereço comercial**.
> - **D-013 (Q-ASS-12):** o cadastro aceita **pessoa jurídica (CNPJ)** e **pessoa física (CPF)**, por exemplo um dentista autônomo.
> - **D-014 (Q-ASS-13):** na v1, a NFS-e da mensalidade é emitida **fora do sistema**; o backoffice só registra o número e anexa o arquivo.
> - **D-015 (Q-ASS-07, 08, 10):** propostas aceitas: faturas na tela de inadimplência só para o titular e quem tem `reports.financial`; vencimento 5 dias após a emissão; troca de plano sem cobrança proporcional, valendo na próxima fatura.
> - **D-094 (Q-ASS-04, Q-ASS-11, 2026-12-30):** a conta só nasce na aprovação, e o titular cria a senha pelo e-mail de boas-vindas; conta bloqueada não gera fatura; suspender e reativar entram neste módulo; o encerramento de conta vira fase própria ([P-8](../progresso/p-8.md), [ADR-0013](../adr/0013-assinaturas-situacao-pelas-datas-e-cobranca-por-porta.md)).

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
| RN-ASS-002 | Um plano tem: nome, descrição, preço em centavos, periodicidade (mensal ou anual), limites (RN-ASS-004), se aparece no site e se está ativo. Preço zero só é aceito em plano fora do site; ele não gera fatura (cortesia). | Nova + Ajustada (D-094) |
| RN-ASS-003 | O site mostra só planos **ativos e visíveis**, ordenados por preço, com os limites de cada um. Planos ativos e não visíveis servem para condições negociadas, atribuídas pelo backoffice. | Nova |
| RN-ASS-004 | Os limites de um plano são: **número de dentistas** (usuários do tipo Profissional ativos), **número de usuários** (todos os usuários ativos, incluindo o titular e os dentistas) e **armazenamento para exames** (GB de arquivos de resultado de exame). Limite vazio = ilimitado. | Nova (D-006) |
| RN-ASS-005 | Alterar preço ou limites de um plano cria uma **nova versão**; as assinaturas existentes continuam na versão contratada até o backoffice migrá-las. O backoffice escolhe as contas que passam para a versão nova. O titular recebe um e-mail, e o preço novo só entra em fatura emitida pelo menos 30 dias depois do aviso (prazo a confirmar com a assessoria jurídica). | Nova + Ajustada (D-094) |
| RN-ASS-006 | Plano com assinaturas não é excluído, só desativado (some do site e não aceita novos cadastros). | Nova |

### 2.1 Aplicação dos limites

| ID | Regra | Status |
|---|---|---|
| RN-ASS-007 | **Dentistas**: convidar um Profissional, ou mudar um Colaborador para Profissional, além do limite é recusado com `PLAN_LIMIT_REACHED` (`limit = professionals`). Convite pendente de Profissional conta no limite. Reativar um Profissional removido conta como acréscimo. | Nova + Ajustada (D-094) |
| RN-ASS-008 | **Usuários**: convidar usuário além do limite é recusado com `PLAN_LIMIT_REACHED` (`limit = users`). Convites pendentes contam no limite. Convite vencido ou cancelado não conta. Reativar um usuário removido conta como acréscimo. | Nova + Ajustada (D-094) |
| RN-ASS-009 | **Armazenamento**: um upload de resultado de exame que faria o total passar do limite é recusado com `PLAN_LIMIT_REACHED` (`limit = exam_storage`). O uso conta os arquivos ativos e os removidos ainda guardados pelo prazo legal. | Nova |
| RN-ASS-010 | Atingir um limite nunca apaga nem bloqueia nada que já existe: só impede o acréscimo. A mensagem sugere pedir troca de plano. | Nova |
| RN-ASS-011 | Quando um plano é trocado por um com limite menor que o uso atual, a troca é permitida, mas novos acréscimos ficam bloqueados até o uso voltar abaixo do limite. O backoffice vê o aviso antes de confirmar. | Nova |
| RN-ASS-012 | O titular vê na aplicação o uso de cada limite (ex.: "3 de 5 dentistas", "12,4 de 20 GB"), com aviso ao passar de 80%. O aviso aparece só na tela de assinatura. | Nova + Ajustada (D-094) |

## 3. Cadastro pelo site

| ID | Regra | Status |
|---|---|---|
| RN-ASS-020 | O cadastro pede: plano escolhido; **dados da clínica** (RN-ASS-026); dados do titular (nome, e-mail, celular); aceite dos **Termos de Uso** e da **Política de Privacidade**, com a versão aceita registrada. A senha **não** é pedida: o titular a cria na aprovação (RN-ASS-031). O cadastro é um **pedido**; a clínica e o usuário só nascem na aprovação. | Nova + Ajustada (D-094) + Ajustada (D-094) |
| RN-ASS-025a | O cadastro começa pela escolha do **tipo de contratante**: **Pessoa jurídica** (clínica com CNPJ) ou **Pessoa física** (profissional autônomo com CPF). O formulário muda conforme o tipo. | Nova (D-013) |
| RN-ASS-026 | **Dados obrigatórios** no cadastro, conforme o tipo (ver a tabela "Dados do contratante" logo abaixo). Em comum aos dois tipos: **nome fantasia** (nome exibido na aplicação, em receitas, atestados e relatórios), **telefone comercial**, **endereço fiscal** completo (CEP, logradouro, número, complemento, bairro, cidade/UF), **endereço comercial** completo (onde o atendimento acontece) e **e-mail para envio da nota fiscal** (padrão: o e-mail do titular). | Nova (D-011, D-012, D-013) |
| RN-ASS-029 | O **endereço fiscal** vai na nota fiscal da mensalidade. O **endereço comercial** aparece nos documentos emitidos aos pacientes (RN-PRO-044) e define a cidade/UF dos feriados da agenda (RN-AGE-040). O cadastro oferece "endereço comercial igual ao fiscal", que copia os dados; depois os dois são editados de forma independente. | Nova (D-012) |
| RN-ASS-027 | A inscrição municipal é guardada como texto (só letras, números e os separadores informados), porque o formato varia de município para município; não há validação de dígito na v1. | Nova |
| RN-ASS-028 | Os dados do contratante podem ser alterados depois pelo titular, na aplicação. A alteração vale para as faturas seguintes; faturas já emitidas guardam uma cópia dos dados do momento da emissão. **Documento (CPF/CNPJ) e tipo de contratante** só são alterados pelo backoffice (ex.: autônomo que abriu empresa passa de PF para PJ, mantendo a mesma conta e os dados). | Nova (D-013) |
| — | **Dados do contratante** (tabela de apoio à RN-ASS-026). | — |
| | • **PJ**: razão social (obrig.), CNPJ válido (obrig.), inscrição municipal (obrig.). | Nova (D-011) |
| | • **PF**: nome completo (obrig., vai na nota no lugar da razão social), CPF válido (obrig.), inscrição municipal (opcional: o autônomo pode ter cadastro de ISS no município). | Nova (D-013) |
| | • O nome fantasia da PF é sugerido como "Consultório {nome}" e pode ser editado. | Nova (D-013) |
| RN-ASS-021 | O e-mail do titular precisa ser confirmado (link de uso único, válido por 24 h) antes de o pedido ir para análise. O link pode ser reenviado. Antes da confirmação, o pedido não reserva o CPF ou CNPJ; sem confirmação em 7 dias, ele é apagado. | Nova + Ajustada (D-094) |
| RN-ASS-022 | Não se aceita cadastro com documento (CPF ou CNPJ) que já tenha conta pendente, ativa, inadimplente, suspensa ou encerrada, nem com e-mail de titular já usado. A mensagem é genérica ("não foi possível concluir; fale com o suporte"), para não revelar quem é cliente. Pedido recusado ou expirado não impede um novo cadastro. Clínica encerrada que quer voltar é criada pelo backoffice (RN-BKO-038). | Nova + Ajustada (D-094, D-096) |
| RN-ASS-023 | O formulário tem captcha e limite de tentativas por IP. O captcha é o mesmo do login, sem serviço de terceiros (D-032). | Nova + Ajustada (D-094) |
| RN-ASS-024 | Ao confirmar o e-mail, o cliente vê "Cadastro recebido, em análise" e recebe e-mail com a mesma informação. Até a aprovação não existe usuário: tentar entrar mostra a mesma mensagem de e-mail ou senha incorretos. | Nova + Ajustada (D-094) |
| RN-ASS-025 | O backoffice também pode criar uma conta já com plano escolhido; ela nasce aprovada por quem criou e o titular recebe convite para definir a senha. Ela também ganha os 60 dias de teste (RN-ASS-040). Conta criada antes deste módulo continua ativa e aparece como "sem plano" no backoffice, com 5 GB e usuários sem limite, até alguém definir o plano. | Nova + Ajustada (D-094) |

## 4. Aprovação no backoffice

| ID | Regra | Status |
|---|---|---|
| RN-ASS-030 | O backoffice lista os pedidos pendentes, do mais antigo para o mais novo, com os dados informados e alertas automáticos (documento inválido, e-mail de domínio descartável). | Nova |
| RN-ASS-031 | **Aprovar** exige escolher o plano final (o pedido ou outro). Aprovar ativa a conta, inicia o **período de teste**, copia os dados iniciais (RN-IAM-004) e envia e-mail de boas-vindas ao titular com a data de fim do teste. A aprovação cria a clínica e convida o titular; o e-mail de boas-vindas traz o link para criar a senha, válido por 72 h, com reenvio pelo backoffice (RN-IAM-010). | Nova + Ajustada (D-094) |
| RN-ASS-032 | **Recusar** exige motivo (interno) e envia ao titular uma mensagem padrão. Os dados do pedido recusado são apagados 90 dias depois da decisão (LGPD), também no pedido expirado. Fica só o registro: data, operador, situação e motivo, sem nome, documento nem e-mail. | Nova + Ajustada (D-094) |
| RN-ASS-033 | Pedido pendente expira automaticamente 30 dias depois da confirmação do e-mail (tratado como recusado sem motivo). O backoffice destaca os que têm mais de 20 dias. | Nova + Ajustada (D-094) |
| RN-ASS-034 | Aprovação e recusa ficam na auditoria do backoffice (operador, IP, data, plano escolhido, motivo). | Nova |

## 5. Período de teste

| ID | Regra | Status |
|---|---|---|
| RN-ASS-040 | Toda conta aprovada ganha **60 dias grátis**, contados da data de aprovação. Durante o teste, valem todas as funcionalidades e os limites do plano escolhido. | Nova (D-009) |
| RN-ASS-041 | Cada documento (CPF ou CNPJ) tem direito a um único período de teste, mesmo que a conta seja encerrada e a clínica volte numa conta nova. Em conta encerrada, vale enquanto o documento constar nas faturas guardadas (RN-BKO-033). | Nova + Ajustada (D-096) |
| RN-ASS-042 | A aplicação mostra ao titular os dias restantes de teste; avisos por e-mail 10 dias e 3 dias antes do fim. | Nova |
| RN-ASS-043 | O backoffice pode prorrogar o teste de uma conta, com motivo (ex.: negociação comercial). | Nova |
| RN-ASS-044 | A primeira fatura é gerada no fim do teste (RN-ASS-050). Não há cobrança durante o teste. | Nova |

## 6. Faturas e cobrança manual

| ID | Regra | Status |
|---|---|---|
| RN-ASS-050 | O sistema gera automaticamente uma **fatura** por ciclo: a primeira no dia seguinte ao fim do teste e as demais a cada mês (ou ano, no plano anual), no mesmo dia do ciclo. A fatura cobre o período que **começa** no dia da emissão. Mês mais curto usa o último dia e volta ao dia original depois (31/01, 28/02, 31/03). "Hoje" é no fuso da clínica. Conta inadimplente ou suspensa **não gera fatura nova**: a cobrança volta no próximo dia do ciclo depois da liberação. | Nova (D-007) + Ajustada (D-094) |
| RN-ASS-051 | A fatura tem: número sequencial, conta, **cópia dos dados fiscais da clínica** na emissão (RN-ASS-028), competência (período coberto), plano e versão, valor (preço da versão do plano, em centavos), data de emissão, vencimento (emissão + 5 dias) e situação: **aberta**, **paga** ou **cancelada**. O número é uma sequência única da plataforma e não é documento fiscal. Sem PDF da fatura na v1. | Nova (D-015) + Ajustada (D-094) |
| RN-ASS-052 | A fatura gerada é enviada por e-mail ao titular, com as **instruções de pagamento** (chave PIX, dados bancários ou link), cadastradas no backoffice como texto da plataforma. | Nova (D-007) |
| RN-ASS-053 | O backoffice **registra o pagamento** de uma fatura (data, forma, valor recebido, observação). Pagamento registrado libera a conta na hora, se ela estiver inadimplente. O valor recebido precisa ser igual ao da fatura, já com o desconto; não há pagamento parcial, multa nem juros na v1. | Nova (D-007) + Ajustada (D-094) |
| RN-ASS-054 | O backoffice pode **cancelar** uma fatura (motivo obrigatório) ou conceder **desconto** nela (motivo obrigatório); nunca apaga. Estorno de pagamento registrado também exige motivo. O desconto não zera a fatura; para isentar, cancela-se. Pagamento estornado reabre a fatura com o vencimento original; se a carência já passou, a conta volta a ficar inadimplente na hora, e o operador vê esse aviso antes de confirmar. | Nova + Ajustada (D-094) |
| RN-ASS-055 | A geração de faturas usa uma porta `BillingGateway`. Na v1, o adaptador é "manual" (gera a fatura e espera o registro do backoffice). Um gateway (PIX/boleto/cartão automático) entra depois, implementando a mesma porta e confirmando o pagamento por webhook. | Nova (D-007) |
| RN-ASS-056 | A geração de fatura é idempotente: rodar a rotina duas vezes no mesmo dia não gera fatura duplicada para o mesmo ciclo. | Nova |
| RN-ASS-057 | **Nota fiscal (NFS-e)**: na v1, a nota é emitida fora do sistema (no portal da prefeitura ou no sistema contábil), com base nos dados fiscais da fatura. O backoffice registra na fatura o número e a data da nota e anexa o PDF/XML, que o titular pode baixar na aplicação. A nota sai para o CNPJ (PJ) ou para o CPF (PF) da fatura. A emissão automática entra depois, atrás de uma porta `InvoiceIssuer`. PDF e XML de até 5 MB cada, em armazenamento privado, fora da cota de exames. | Nova (D-011, D-014) + Ajustada (D-094) |

## 7. Inadimplência

| ID | Regra | Status |
|---|---|---|
| RN-ASS-060 | Fatura aberta e vencida entra em **carência por 10 dias corridos** após o vencimento. Durante a carência, a aplicação funciona normalmente e mostra um **aviso no topo** ("Fatura vencida em dd/mm; regularize até dd/mm para evitar o bloqueio"). O aviso aparece só para o titular e para quem tem `reports.financial`. O titular recebe também um e-mail na entrada da carência. | Nova (D-008) + Ajustada (D-094) |
| RN-ASS-061 | No **11º dia** após o vencimento ainda em aberto, a conta passa a **inadimplente** (automaticamente, pelo agendador, com base no `Clock` e no fuso da conta) e publica `SubscriptionBecameDelinquent` (V1). A situação é decidida pelas datas, conferidas a cada acesso; a rotina diária só publica o evento e avisa o titular por e-mail. | Nova (D-008) + Ajustada (D-094) |
| RN-ASS-062 | Em conta inadimplente, o login funciona, mas **qualquer acesso** cai na **tela de inadimplência**. Ela informa a situação, **lista as faturas em aberto** (número, competência, valor, vencimento, dias em atraso), mostra as instruções de pagamento e o contato do suporte. Nenhuma outra tela ou endpoint de negócio responde: a API devolve `ACCOUNT_DELINQUENT` (402). Continuam funcionando: entrar, sair, recuperar senha, ver a própria situação, as faturas e as notas fiscais (RN-ASS-063). | Nova (D-008) + Ajustada (D-094) |
| RN-ASS-063 | A lista de faturas e as instruções de pagamento na tela de inadimplência aparecem para o **titular** e para quem tem `reports.financial`. Os demais usuários veem só o aviso de que a conta está bloqueada por pendência financeira e que devem procurar o titular. | Nova (D-015) |
| RN-ASS-064 | Na inadimplência, os dados da clínica ficam intactos. Os **links públicos de anamnese** já enviados aos pacientes continuam funcionando, para não prejudicar o paciente. Em conta **suspensa**, os links param de funcionar. | Nova + Ajustada (D-094) |
| RN-ASS-065 | Ao registrar o pagamento de **todas** as faturas vencidas além da carência, a conta volta a **ativa** na hora, e o acesso é liberado na próxima requisição (`SubscriptionReactivated`). | Nova (D-008) |
| RN-ASS-066 | A conta inadimplente **nunca é encerrada automaticamente**: permanece inadimplente, com os dados preservados, até pagar ou até o backoffice decidir encerrá-la manualmente (motivo obrigatório, aviso de 30 dias se o titular não pediu, confirmação digitando o nome da conta, auditoria). O backoffice vê há quantos dias cada conta está inadimplente para apoiar a decisão. | Nova (D-010) + Ajustada (D-096) — destino dos dados: RN-BKO-031 a RN-BKO-037 (D-017, D-096) |
| RN-ASS-067 | **Conta encerrada** não gera fatura nova nem recebe cobrança por e-mail. A fatura em aberto continua em aberto: o backoffice registra o pagamento ou cancela, com motivo. Devolução de plano anual interrompido é feita fora do sistema. | Nova (D-096) |

## 8. Situações da assinatura

| De \ Para | Ativa (teste) | Ativa | Inadimplente | Suspensa | Encerrada | Recusada |
|---|---|---|---|---|---|---|
| **Pendente** | aprovação | — | — | — | — | recusa ou expiração |
| **Ativa (teste)** | — | fim do teste | — | backoffice | backoffice | — |
| **Ativa** | — | — | automático (RN-ASS-061) | backoffice | backoffice | — |
| **Inadimplente** | — | pagamento (RN-ASS-065) | — | backoffice | backoffice | — |
| **Suspensa** | — | backoffice | — | — | backoffice | — |
| **Encerrada** | desfazer em 7 dias | desfazer em 7 dias | desfazer em 7 dias | desfazer em 7 dias | — | — |

- **Inadimplente** é automática e é resolvida pelo pagamento. **Suspensa** é manual (backoffice, com motivo) e é resolvida só pelo backoffice.
- Suspender encerra as sessões na hora. Reativar devolve a conta à situação que as datas indicarem (teste, ativa ou inadimplente); a suspensão não estica o teste (D-094).
- **Pendente** e **Recusada** são situações do pedido de cadastro: a conta ainda não existe (D-094). O encerramento fica numa fase própria (D-094).
- **Encerrada** é definitiva depois de 7 dias. Antes disso, o backoffice pode desfazer, e a conta volta à situação que as datas e a suspensão indicarem (RN-BKO-037, D-096).
- Login permitido: ativa (teste ou paga) normalmente; inadimplente só para a tela de inadimplência. Pendente, suspensa, encerrada e recusada não entram (RN-IAM-005).

## 9. Troca de plano

| ID | Regra | Status |
|---|---|---|
| RN-ASS-070 | A clínica pode **pedir** troca de plano pela aplicação (só o titular). A troca só vale após confirmação no backoffice. Há um pedido em aberto por vez; um novo substitui o anterior. Durante o teste, o titular pede quantas vezes quiser, e o fim do teste não muda. | Nova (D-005) + Ajustada (D-094) |
| RN-ASS-071 | A troca confirmada vale a partir da **próxima fatura**; não há cobrança proporcional na v1. Os novos limites valem na hora da confirmação. No plano anual, o preço novo vale na renovação. | Nova (D-015) + Ajustada (D-094) |
| RN-ASS-072 | O titular vê plano atual, limites e uso, situação da assinatura, faturas (abertas e pagas) e histórico de pedidos de troca. | Nova |

## 10. Eventos de integração (V1)

`AccountSignupRequested`, `AccountApproved`, `AccountRejected`, `TrialEndingSoon`, `TrialEnded`, `InvoiceIssued`, `InvoicePaid`, `InvoiceCancelled`, `SubscriptionBecameDelinquent`, `SubscriptionReactivated`, `SubscriptionPlanChangeRequested`, `SubscriptionPlanChanged`, `SubscriptionSuspended`, `SubscriptionEnded`.

## 11. Critérios de aceite

- CA-ASS-001: um cadastro completo com e-mail confirmado aparece como pendente no backoffice; não existe clínica nem usuário até a aprovação, e a tentativa de entrar responde `INVALID_CREDENTIALS`. Aprovado, o titular cria a senha pelo link e entra.
- CA-ASS-002: aprovação em 01/03 → teste até 30/04 (60 dias); a primeira fatura é emitida em 01/05 e vence em 06/05.
- CA-ASS-003: com a fatura vencida em 06/05 e o relógio em 16/05 (10º dia), a aplicação funciona e mostra o aviso; em 17/05 (11º dia), qualquer endpoint de negócio responde 402 `ACCOUNT_DELINQUENT` e a tela de inadimplência lista a fatura.
- CA-ASS-004: em conta inadimplente, o titular vê a lista de faturas; uma recepcionista sem `reports.financial` vê só o aviso.
- CA-ASS-005: o backoffice registra o pagamento → a próxima requisição de qualquer usuário da conta funciona normalmente.
- CA-ASS-006: o mesmo CNPJ não ganha segundo período de teste.
- CA-ASS-007: com limite de 2 dentistas, a tentativa de tornar Profissional um terceiro usuário falha com `PLAN_LIMIT_REACHED` / `professionals`; com 20 GB de limite e 19,9 GB usados, o upload de 200 MB falha com `exam_storage`.
- CA-ASS-008: rodar a geração de faturas duas vezes no mesmo dia gera uma única fatura por ciclo.
- CA-ASS-009: plano inativo ou invisível não aparece no site; cadastro forjado com o ID dele é recusado com `SUBSCRIPTION_PLAN_UNAVAILABLE`.
- CA-ASS-010: link de anamnese enviado antes da inadimplência continua funcionando durante ela.
- CA-ASS-011: cadastro sem razão social, sem nome fantasia, com CNPJ inválido, sem inscrição municipal, sem telefone e sem endereço comercial é recusado com todas as violações de uma vez (`COMPANY_NAME_REQUIRED`, `TRADE_NAME_REQUIRED`, `CNPJ_INVALID`, `MUNICIPAL_REGISTRATION_REQUIRED`, `PHONE_REQUIRED`, `BUSINESS_ADDRESS_REQUIRED`).
- CA-ASS-015: cadastro PF com nome completo, CPF válido, sem inscrição municipal e com os dados comuns é aceito; o mesmo formulário como PJ sem inscrição municipal é recusado com `MUNICIPAL_REGISTRATION_REQUIRED`.
- CA-ASS-016: CPF já usado em outra conta (pendente, ativa etc.) recusa o cadastro com a mensagem genérica, igual ao CNPJ.
- CA-ASS-017: o backoffice muda uma conta de PF para PJ; a fatura seguinte sai com razão social e CNPJ, e as anteriores continuam com nome e CPF.
- CA-ASS-014: com "endereço comercial igual ao fiscal", os dois endereços são gravados iguais; alterar depois um deles não altera o outro.
- CA-ASS-012: o titular altera o endereço fiscal; a fatura já emitida continua com o endereço antigo e a próxima sai com o novo.
- CA-ASS-018: pedido sem e-mail confirmado não impede outro cadastro com o mesmo CNPJ; confirmado, impede.
- CA-ASS-019: primeira fatura em 31/01 → as seguintes em 28/02 e 31/03.
- CA-ASS-020: conta bloqueada por dois ciclos e depois paga não tem fatura desses ciclos; a próxima sai no primeiro dia de ciclo depois do pagamento.
- CA-ASS-021: estornar o pagamento de fatura vencida há mais de 10 dias bloqueia a conta na requisição seguinte.
- CA-ASS-013: uma conta inadimplente há 200 dias continua inadimplente (nenhuma rotina a encerra).
- CA-ASS-022: conta encerrada com uma fatura em aberto passa pelo dia do ciclo e não ganha fatura nova nem e-mail de cobrança.

## 12. Questões em aberto

Nenhuma. Respondidas pela D-094:

- ~~Q-ASS-04~~: confirmados os prazos de 30 dias (pedido pendente) e 90 dias (dados do pedido recusado ou expirado) (RN-ASS-032, RN-ASS-033).
- ~~Q-ASS-11~~: sim, quantas vezes quiser, sempre com o aceite do backoffice (RN-ASS-070).

# TP-2 — Aprovação e parcelas

Etapa da Fase 7 (D-087, ordem da B12), janela C, branch `feat/f7-tp-2-aprovacao`. Aprova o orçamento com as condições de pagamento e cria o módulo `Receivables` (schema `receivables`), que abre as parcelas a partir do evento da aprovação.

## Situação

- **Pronta na branch.** Verdes: testes do que mudou, Larastan, lint, cobertura de RN e arquitetura. `make mutate-quick` com os testes da etapa: 89,04%. Sobram os casts do repositório e três regras de formato (`nullable`) das requisições.
- **Integração:** espera a liberação da janela A. A `feat/fase-5-prontuario` está congelada até o fechamento da fase 5.
- **Sem front:** as telas são da TP-6, depois do ok dos protótipos.

## O que entrou

- **Aprovação (`TreatmentPlans`):**
  - `POST /treatment-plans/{plan}/approval`, liberado para quem pode editar o plano (RN-PLA-021, RN-PLA-025);
  - exige ao menos 1 item (RN-PLA-004); orçamento vencido também é aprovado (RN-PLA-026);
  - a situação passa a `approved`; o desconto em % fica congelado no valor que tinha (RN-PLA-012);
  - auditoria `treatment.plan_approved`;
  - publica `treatment_plans.plan_approved.v1` (`TreatmentPlans\Contracts\Events\V1\TreatmentPlanApproved`) pelo outbox, na mesma transação;
  - o plano aprovado não muda mais por `PUT`, recusa, descarte ou nova aprovação (`PLAN_NOT_DRAFT`); o aditivo é da TP-4;
  - `GET /treatment-plans/{plan}/installment-proposal` devolve a divisão padrão, sem gravar nada;
  - a visão do plano ganha `approval` (quem, quando, forma, número de parcelas, entrada).
- **Módulo `Receivables`:**
  - entra em `config/modules.php` com o schema `receivables`;
  - `payments.manage` saiu da lista planejada do `IdentityAccess` e foi para `Receivables\Contracts\Permissions`, com a mesma chave e o mesmo texto (T-079);
  - regras das parcelas no domínio (`InstallmentSchedule`), oferecidas ao `TreatmentPlans` pelo contrato `InstallmentSchedules`:
    - centavos da divisão na primeira parcela (RN-FIN-001, CA-FIN-001);
    - vencimentos mensais no dia da primeira, ou no último dia do mês que não tem esse dia (RN-FIN-002, CA-FIN-003);
    - parcelas editadas precisam somar o valor do plano (RN-FIN-003, CA-FIN-002);
    - entrada é a primeira parcela, paga na aprovação (RN-FIN-004);
    - sete formas de pagamento, cada parcela com a sua (RN-FIN-005);
    - de 1 a 24 parcelas (RN-FIN-006, CA-FIN-006);
  - agregado `PlanAccount` (um por plano aprovado), com parcelas e pagamentos;
  - consumidor `OpenPlanAccount` do evento, pelo `InboxGuard` (CA-FIN-004);
  - `GET /treatment-plans/{plan}/installments`, com `plans.view` (RN-PLA-005): parcelas, pago, saldo, situação (aberta, parcial, paga), marca "em atraso" (RN-FIN-020) e valor em aberto do plano (RN-FIN-021).
- **Banco:**
  - `2026_12_26_000750`: colunas da aprovação em `treatment.plans`;
  - `000760` cria o schema `receivables`; `000770` cria `plan_accounts`, `installments` e `payments`;
  - todas as tabelas com `tenant_isolation`.
- **Testes:**
  - `tests/Feature/TreatmentPlans/PlanApprovalHttpTest.php` (15);
  - `tests/Unit/Receivables/InstallmentRulesTest.php` (7);
  - `tests/Integration/Receivables/OpenPlanAccountTest.php` (2);
  - sondas de permissão e de isolamento para as 3 rotas novas;
  - 11 linhas novas no `rn-required.txt`;
  - códigos de erro na seção "Receivables" de `docs/api/erros.md`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-277 | **Onde ficam as regras das parcelas.** No `Receivables`, oferecidas pelo contrato `InstallmentSchedules`. A aprovação confere as parcelas na hora e responde 422 com todas as violações (`VALIDATION_FAILED`). O evento leva as parcelas já conferidas, e o consumidor só as grava. Assim, um erro do usuário nunca vira falha assíncrona. |
| T-278 | **Parcela de R$ 0,00.** É aceita, porque nenhuma RN a proíbe e um plano de R$ 0,00 precisa ser aprovado. Já a entrada exige primeira parcela com valor (`DOWN_PAYMENT_INVALID`). Registrar a entrada é registrar pagamento, então também exige `payments.manage` (RN-FIN-009). |
| T-279 | **Corpo da aprovação.** Leva `payment_method` e uma de duas formas: `installments_count` com `first_due_date` opcional (padrão hoje), que gera a divisão padrão; ou `installments[]`, cada uma com `amount_cents`, `due_date` e `payment_method` opcional (padrão: a forma do plano). Os vencimentos digitados são livres: nenhuma RN impõe ordem nem proíbe data passada. A redistribuição ao editar uma parcela (RN-FIN-003) é comportamento da tela (TP-6); o servidor só confere a soma. |
| T-280 | **Conta do plano no `Receivables`.** O id é o do plano. A conta guarda número, paciente, responsável, valor e data da aprovação, para as listas e para a data mínima de pagamento da TP-3. Por ora o papel da aplicação só tem `SELECT` e `INSERT` nessas tabelas; o `UPDATE` entra na TP-3, com os pagamentos. |
| T-281 | **Desconto congelado.** Na aprovação, o desconto em % vira valor em `frozen_discount_cents` (RN-PLA-012). O tipo e o número continuam guardados, para mostrar. |
| T-282 | **Entrada e evento.** O evento se chama `treatment_plans.plan_approved.v1`. A entrada é gravada pelo consumidor com data igual à da aprovação e forma igual à da primeira parcela, e fica na auditoria (`receivables.down_payment_recorded`). O evento `InstallmentPaid` (RN-FIN-015) entra na TP-3, junto com o registro de pagamentos. |

## O que ficou de fora e por quê

- **Pagamentos, estorno, nota fiscal, inadimplência e listas com filtros (RN-FIN-007 a 023):** TP-3.
- **Execução dos itens, conclusão, aditivo e cancelamento com devolução:** TP-4. O plano aprovado ainda não muda.
- **Redistribuição interativa das parcelas (RN-FIN-003):** na tela da TP-6 (T-279).
- **Tipos do `api-client`:** na TP-6, junto com a tela.

## Próximo passo

TP-3: registrar pagamento (parcial, com saldo), estorno com motivo, nota fiscal, mudança de vencimento e forma de parcela não paga, `InstallmentPaid` e `InstallmentPaymentReversed`, atraso e inadimplência (RN-FIN-007 a 023, CA-FIN-005 e 007).

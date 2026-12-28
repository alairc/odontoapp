# TP-6b — Telas da aprovação e dos pagamentos

Janela B, branch `feat/f7-tp-6b-telas-financeiro`, saída da `feat/fase-5-prontuario` em `e394fd4`. Só front, sobre o back-end da TP-2, TP-3 e TP-5.

O dono do produto aceitou a proposta em 2026-12-27, a partir do protótipo PlanoTratamento (etapas "Aprovação" e "Tratamento e pagamentos"). No mesmo dia, a antiga TP-6b foi dividida em três:

- **TP-6b** (esta): aprovação, parcelas e pagamentos;
- **TP-6c**: vida do plano aprovado, com o protótipo PlanoAcoes;
- **TP-6d**: lista geral, com o protótipo PlanosLista.

## O que entrou

- **`api-client`:**
  - tipos `PaymentMethod`, `InstallmentTerms`, `InstallmentProposal`, `PlanApprovalRequest`, `PlanAccount`, `PlanInstallment`, `InstallmentPayment`, `InstallmentStatus`, `PatientReceivables`, `TreatmentPlanItemStatus` e `PlanItemExecution`;
  - `TreatmentPlan` ganhou os status `approved`, `concluded` e `cancelled`, e os campos `approval`, `conclusion`, `cancellation` e `may_*`;
  - rotas `installment-proposal`, `approval`, `pdf`, `installments` (GET e PATCH), `invoice`, `payments`, `reversal`, `receipt` e `patients/{patient}/receivables`.
- **`plans.ts`:**
  - rótulos das formas de pagamento (RN-FIN-005), limite de 24 parcelas (RN-FIN-006) e `daysBetween`;
  - `usePlanAccount`, que espera a conta abrir (T-248), e `usePatientReceivables`;
  - `redistribute` (RN-FIN-003).
- **`planParts.tsx`:**
  - etapas, cabeçalho do plano, situação e título ("Orçamento #" ou "Plano #");
  - janela de confirmação;
  - "Imprimir orçamento" com as condições propostas (D-088) e "Imprimir plano (PDF)".
- **Orçamento:** "Aprovar plano" (precisa de `may_edit` e de ao menos um item) e "Imprimir orçamento (PDF)". Os dois ficam desabilitados com alterações não salvas.
- **`PlanApproval`:**
  - parcelas, 1º vencimento (padrão hoje, no fuso da clínica) e forma;
  - lista proposta pelo servidor, com valor, vencimento e forma editáveis por parcela;
  - soma comparada ao valor do plano;
  - entrada (RN-FIN-004) só com `payments.manage`;
  - erros do servidor mostrados por parcela.
- **`PlanAccountView`, o plano aprovado:**
  - valor, pago e falta pagar, com barra de progresso;
  - "Situação: Financeiro … · Clínico …";
  - próxima ação: parcela atrasada com "Receber agora", senão a próxima parcela;
  - aba **Parcelas**, por parcela:
    - situação: paga, parcial com saldo, em atraso com os dias, a vencer ou cancelada;
    - marca de nota fiscal (RN-FIN-012);
    - "Receber" ou "Receber saldo";
    - "Alterar" vencimento ou forma (RN-FIN-007);
    - pagamentos com "Recibo (PDF)" (RN-FIN-016) e "Estornar" com motivo (RN-FIN-014); o estornado fica riscado, com quem estornou e o motivo;
  - aba **Tratamento**: itens com dente ou região e situação, só leitura;
  - avisos de plano cancelado (devolução e retenção) e de tratamento concluído.
- **Janela "Receber parcela x de y":**
  - valor integral ou outro valor (RN-FIN-013), com o aviso do saldo que fica;
  - forma e data, com a data sugerida pelo servidor (no cartão de crédito, o vencimento; RN-FIN-011).
- **Aba Planos da ficha:** o plano aprovado mostra "Pago R$ X de R$ Y", o atraso ou "quitado"/"em dia", uma barra e "Falta pagar".
- **Testes:**
  - novos: `PlanApproval.test.tsx` (13) e `PlanAccountView.test.tsx` (12);
  - acrescentados: `plans.test.ts` (3), `PlansTab.test.tsx` (2) e `PlanPage.test.tsx` (ajustes);
  - fixtures `APPROVED` e `ACCOUNT` em `planFixtures.ts`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-247 | **Aprovação:** a tela sempre envia as parcelas que mostra (`installments[]`, T-279). Elas partem da proposta do servidor, que é pedida de novo quando mudam o número de parcelas, o 1º vencimento ou a forma. A forma não tem padrão: sem escolha, não há parcelas. A redistribuição (RN-FIN-003) acontece ao sair do campo de valor. O que sobra do valor do plano vai para as parcelas seguintes, com os centavos na primeira delas, e as anteriores não mudam. Valor maior que o que sobra, ou mudança na última parcela, não redistribui: a tela mostra que a soma não bate e não deixa confirmar. A entrada aparece só para quem tem `payments.manage`, porque registrá-la é registrar pagamento (T-278). |
| T-248 | **Conta do plano:** as parcelas são gravadas pelo consumidor do evento de aprovação (T-277). Por isso, logo depois de aprovar, `GET …/installments` pode responder `PLAN_INSTALLMENTS_NOT_FOUND`. A tela mostra "Preparando as parcelas…" e pergunta de novo a cada 1,5 s até a conta abrir. "Estornar" e "Recibo (PDF)" ficam em cada pagamento, e não na linha da parcela como no protótipo, porque uma parcela pode ter vários pagamentos (RN-FIN-013) e o estorno é do pagamento inteiro (RN-FIN-014). "Alterar" aparece nas parcelas em aberto ou parciais, que são as que o servidor aceita. As ações de pagamento seguem o `may_manage_payments` da conta. |
| T-249 | **Impressão e aba Tratamento:** o plano aprovado, concluído ou cancelado imprime direto, sem pedir condições, porque o servidor ignora a query depois da aprovação (T-246). A aba Tratamento é só leitura: marcar realizado, desfazer, encerrar, aditivo e cancelamento são da TP-6c. A aba Planos da ficha só pede `GET /patients/{patient}/receivables` quando há algum plano aprovado. |

## Como verificar

Rodar `make front-test`, ou só os testes da etapa:

`make front-vitest f="app/src/routes/PlanApproval.test.tsx app/src/routes/PlanAccountView.test.tsx app/src/routes/PlanPage.test.tsx app/src/routes/PlansTab.test.tsx app/src/plans.test.ts"`

## O que ficou de fora e por quê

- **TP-6c:**
  - marcar realizado, com data e profissional, e desfazer;
  - "Encerrar tratamento" com motivo;
  - aditivo, sem o campo "Observação do aditivo", que o servidor não guarda;
  - cancelamento com devolução e retenção.
- **TP-6d:** lista "Planos e contas a receber" e item "Planos" no menu.
- **"Histórico do plano" do protótipo PlanoAcoes:** o back-end não tem essa linha do tempo; fica como proposta.
- **Cartão do plano no resumo da ficha:** o resumo ainda não mostra planos. Fica para a TP-6d ou para uma etapa própria, com o ok do dono.

## Próximo passo

Integrar:

1. marcar "Integrando";
2. trazer a integração e rodar `make front-test`;
3. registrar no `PROGRESS.md` (T-247 a T-249) e fazer o merge.

Depois disso, a TP-6c e a TP-6d ficam livres para começar.

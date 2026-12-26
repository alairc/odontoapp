# TP-3 — Pagamentos, estorno, nota fiscal, atraso e inadimplência

Etapa da Fase 7 (D-087, ordem da B12), janela C, branch `feat/f7-tp-3-pagamentos`, saída da TP-2 (`d938451`) com o ok do dono. Completa o módulo `Receivables`: pagamentos (inteiros ou parciais), estorno, nota fiscal, mudança de parcela, situação do plano e inadimplência do paciente.

## Situação

- **Pronta na branch.** Verdes: suíte completa do back-end (1.937 testes), Larastan, lint, cobertura de RN (181/181) e arquitetura. `make mutate-quick` com os testes da etapa: 86,88%. Das 61 mutações que sobram, 52 são casts do repositório e regras da `InstallmentSchedule` (TP-2, coberta pelos testes dela); as outras são equivalentes ou regras `sometimes` das requisições.
- **Integração:** depois da TP-2, quando a janela A liberar a `feat/fase-5-prontuario`.
- **Sem front:** as telas são da TP-6b, depois do ok dos protótipos.

## O que entrou

- **Pagamento** (`POST /treatment-plans/{plan}/installments/{installment}/payments`, com `payments.manage`, RN-FIN-009):
  - informa data, forma e valor (RN-FIN-010);
  - a data não é futura nem anterior à aprovação; antes do vencimento pode (CA-FIN-007);
  - valor menor que o saldo deixa a parcela "parcialmente paga", com o mesmo vencimento (RN-FIN-013);
  - valor maior que o saldo é recusado com `PAYMENT_EXCEEDS_BALANCE` (CA-FIN-005);
  - publica `receivables.installment_paid.v1` (RN-FIN-015);
  - auditoria `receivables.payment_recorded`.
- **Estorno** (`POST /treatment-plans/{plan}/payments/{payment}/reversal`, com `payments.manage`):
  - exige motivo e estorna o pagamento inteiro (RN-FIN-014);
  - o pagamento fica guardado, marcado com quem, quando e por quê;
  - o valor volta ao saldo da parcela;
  - segundo estorno do mesmo pagamento: `PAYMENT_ALREADY_REVERSED`;
  - publica `receivables.installment_payment_reversed.v1`;
  - auditoria `receivables.payment_reversed`, com o motivo.
- **Nota fiscal** (`PUT /treatment-plans/{plan}/installments/{installment}/invoice`):
  - marca sim ou não, em qualquer parcela, a qualquer momento (RN-FIN-012);
  - auditoria `receivables.invoice_marked` só quando a marca muda.
- **Mudança de parcela** (`PATCH /treatment-plans/{plan}/installments/{installment}`, com `version`):
  - muda o vencimento e a forma prevista de parcela não quitada (RN-FIN-007);
  - parcela quitada: `INSTALLMENT_ALREADY_PAID`;
  - o valor não muda: isso é do aditivo (TP-4);
  - auditoria `receivables.installment_rescheduled`, com o antes e o depois.
- **Parcelas do plano** (`GET /treatment-plans/{plan}/installments`) ganharam:
  - `version`, `overdue_cents`, `settled` (RN-FIN-021) e `may_manage_payments`;
  - por parcela, `suggested_paid_on` (RN-FIN-011);
  - por pagamento, quem registrou e quando, e o estorno com nome, data e motivo.
- **Situação do paciente** (`GET /patients/{patient}/receivables`, com `plans.view`):
  - por plano aprovado: pago, em aberto, em atraso e quitado;
  - no total: em aberto, em atraso e número de parcelas em atraso;
  - `defaulting` (inadimplente) quando há ao menos uma parcela em atraso, mesmo que parcialmente paga (RN-FIN-020, RN-FIN-022).
- **Entrada:** o pagamento da entrada, gravado na aprovação, também publica `receivables.installment_paid.v1`.
- **Banco:** `2026_12_26_000780` acrescenta as colunas do estorno em `receivables.payments`. Um CHECK exige o estorno completo: tudo nulo ou tudo preenchido, com motivo. A aplicação ganha `UPDATE` nas três tabelas do módulo, sem `DELETE`.
- **Testes:**
  - `tests/Feature/Receivables/PaymentsHttpTest.php` (13);
  - `tests/Unit/Receivables/PaymentRulesTest.php` (7);
  - `tests/Integration/Receivables/PlanAccountRepositoryTest.php` (4);
  - o teste da entrada (TP-2) confere também o evento;
  - sondas de permissão e de isolamento para as 5 rotas novas;
  - 10 linhas novas no `rn-required.txt`;
  - códigos de erro na seção "Receivables" de `docs/api/erros.md`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-283 | **Rotas, versão e validação.** As rotas ficam sob `treatment-plans/{plan}`. Respondem com as parcelas do plano, já atualizadas. Pagamento, estorno e nota fiscal não pedem `version`: a versão gravada da conta protege contra dois pagamentos ao mesmo tempo, que passariam do saldo (`VERSION_CONFLICT`). A mudança de parcela é edição, então leva `version`. A validação tem duas etapas: primeiro formato e obrigatórios (`DATE_REQUIRED`, `DATE_INVALID`, `PAYMENT_METHOD_*`, `PAYMENT_AMOUNT_REQUIRED`); depois as regras do pagamento, todas juntas. A data do pagamento é obrigatória na API; o "padrão hoje" da RN-FIN-010 fica com a tela. |
| T-284 | **Parcela não paga e estorno.** "Não paga" (RN-FIN-007) quer dizer "não quitada": a parcialmente paga ainda muda de vencimento e de forma. No `PATCH`, campo ausente mantém o valor atual. O motivo do estorno tem de 1 a 500 caracteres, normalizado como os textos do plano. Fica na própria linha do pagamento, que só muda nas colunas do estorno. O motivo vai para a auditoria, não para o evento (texto livre). A entrada também pode ser estornada. |
| T-285 | **Data sugerida e eventos.** `suggested_paid_on` é hoje; no cartão de crédito é o vencimento, limitado entre a aprovação e hoje, porque a data do pagamento não pode ser futura (RN-FIN-010, RN-FIN-011). `receivables.installment_paid.v1` e `receivables.installment_payment_reversed.v1` levam os ids, o número da parcela, o valor e o saldo da parcela e do plano depois da mudança. A entrada publica `installment_paid` pelo consumidor, dentro da transação do `InboxGuard`. |
| T-286 | **Inadimplência e lista geral.** A situação do paciente sai em `GET /patients/{patient}/receivables`, com `plans.view` (a mesma das parcelas). Os relatórios (PRD-007) poderão usar a mesma regra por um contrato quando chegarem. A lista geral de planos e contas com filtros (RN-FIN-023) não entrou: precisa de nome do paciente, procedimento, tabela e responsável, que são de outros módulos, e merece uma etapa própria. |

## O que ficou de fora e por quê

- **Lista geral de planos e contas com filtros e totais (RN-FIN-023):** exige consultas a outros módulos e paginação com filtros financeiros (T-286). Virou a etapa TP-3b do quadro, com o ok do dono; a TP-6b depende dela.
- **Recibo em PDF (RN-FIN-016):** TP-5.
- **Parcelas no cancelamento e no aditivo:** TP-4.
- **Telas e tipos do `api-client`:** TP-6b.

## Próximo passo

Integrar a TP-2 e depois a TP-3, quando a janela A liberar. Depois, a TP-4 (execução, conclusão, aditivo e cancelamento com devolução), ou a TP-3b (lista geral, RN-FIN-023).

# TP-4 — Execução, conclusão, aditivo e cancelamento com devolução

Etapa da Fase 7 (ordem da B12). Janela C, branch `feat/f7-tp-4-execucao`, saída da TP-3b (`2614588`). Entrega o back-end da vida do plano depois da aprovação: execução por unidade, conclusão, cancelamento com devolução e aditivo.

## Situação

- **Pronta na branch.** Verdes:
  - suíte completa do back-end;
  - Larastan, lint e arquitetura;
  - cobertura de RN (189/189).
- **Mutação:** mutação dos testes da etapa 68,06% (os sobreviventes são em maioria mensagens de exceção, casts do repositório e checagens de versão feitas duas vezes, no caso de uso e no agregado; depois dela entraram testes da divisão do aditivo, das invariantes da devolução e do desfazer com versão velha); 1.973 testes.
- **Integração:** depois da TP-2, da TP-3 e da TP-3b, quando a janela A liberar a `feat/fase-5-prontuario`.

## O que entrou

### Execução e conclusão (RN-PLA-014, RN-PLA-027)

- **Realizar uma unidade:** `POST /treatment-plans/{plan}/items/{item}/executions`, com `version`, `performed_on` e `professional_id`.
  - A data é hoje, se não vier, e nunca é futura.
  - O profissional, se não vier, é o próprio usuário, desde que ele seja profissional.
- **Desfazer uma unidade:** `DELETE /treatment-plans/{plan}/executions/{execution}`, com `version`. O registro fica, marcado como desfeito, com quem desfez e quando.
- **O plano mostra:**
  - por item: `status` (`pending`, `done` ou `cancelled`), `done_units`, `executions` e `cancellation`;
  - no plano: `conclusion`, `may_execute` e `may_close`.
- **Conclusão sozinha:** o plano fica `concluded` quando todos os itens estão realizados ou cancelados. Desfazer uma unidade reabre o plano.
- **"Encerrar tratamento":** `POST /treatment-plans/{plan}/closure`, com motivo.
  - Os itens pendentes são cancelados, mas o valor deles continua no plano.
  - As parcelas não mudam.
- **Permissão:** o responsável pelo plano, ou quem tem `plans.edit_any`.

### Cancelamento com devolução (RN-PLA-040, RN-PLA-041)

- **`DELETE` de plano aprovado** agora responde `PLAN_APPROVED_CANNOT_BE_DELETED` (CA-PLA-003).
- **Cancelar:** `POST /treatment-plans/{plan}/cancellation`, com `reason`.
  - O que foi pago se divide entre devolução e retenção:
    - devolução: `refund_cents`, `refunded_on` e `refund_method`;
    - retenção: `retained_cents` e `retention_reason`.
  - A soma das duas precisa dar o total pago, que vem do novo contrato `Receivables\Contracts\PlanAccounts`.
  - **Permissão:** o responsável pelo plano, ou quem tem `plans.delete_any`.
- **Eventos:**
  - `treatment_plans.plan_cancelled.v1`: o `Receivables` cancela as parcelas não quitadas e mantém as pagas;
  - `treatment_plans.plan_refund_registered.v1`: só quando há devolução.
- **Depois do cancelamento, a conta:**
  - mostra `cancellation` e parcelas `cancelled`;
  - não aceita pagamento, estorno nem mudança de parcela (`ACCOUNT_CANCELLED`);
  - sai da lista geral (`GET /plan-accounts`);
  - aparece como `cancelled` no resumo do paciente.

### Aditivo (RN-PLA-030, RN-PLA-033)

- **Prévia:** `POST /treatment-plans/{plan}/amendment-preview`. Mostra o valor e as parcelas antes e depois, sem gravar nada.
- **Aditivo:** `POST /treatment-plans/{plan}/amendments`.
  - Os dois recebem `version`, `items` (no formato do orçamento) e `new_installment` (`due_date`, `payment_method`).
- **Regras dos itens:**
  - item pendente que fica fora da lista é cancelado e sai do valor;
  - item com unidade realizada só muda a quantidade, e nunca abaixo das unidades feitas;
  - item cancelado não muda;
  - item novo vem do catálogo, pela tabela do plano;
  - o desconto congelado na aprovação continua valendo.
- **Evento `treatment_plans.plan_amended.v1`:** o `Receivables` ajusta só as parcelas não pagas.
  - Valor maior: a diferença se divide igualmente entre elas, com os centavos na primeira.
  - Se todas já estiverem pagas, vira uma parcela nova, que pede vencimento (`AMENDMENT_DUE_DATE_REQUIRED`).
  - Valor menor: sai da última para a primeira, nunca abaixo do que cada parcela já recebeu.
  - Abaixo do total pago, o aditivo é recusado (`AMENDMENT_BELOW_PAID`, CA-PLA-008).
- **Permissão:** o responsável pelo plano, ou quem tem `plans.edit_any`.

### Banco

- **`2026_12_26_000800` (`treatment`):**
  - em `plans`: motivo do encerramento ou do cancelamento, e devolução e retenção;
  - em `plan_items`: o cancelamento de cada item;
  - tabela nova `plan_item_executions`, com RLS.
  - Os itens do plano aprovado passam a ser atualizados no lugar, em vez de regravados: a posição virou chave única adiada.
- **`2026_12_26_000810` (`receivables`):**
  - cancelamento da conta;
  - marca `cancelled` na parcela;
  - o número da parcela agora pode passar de 24.

### Testes

- `tests/Feature/TreatmentPlans/PlanExecutionHttpTest.php` (6)
- `tests/Feature/TreatmentPlans/PlanCancellationHttpTest.php` (7)
- `tests/Feature/TreatmentPlans/PlanAmendmentHttpTest.php` (7)
- `tests/Unit/Receivables/AccountChangeRulesTest.php` (3)
- Sondas de permissão e de isolamento para as 6 rotas novas.
- 7 RN novas no `rn-required.txt`.
- Códigos de erro em `docs/api/erros.md`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-290 | **Execução por unidade.** Cada unidade é um registro com data (não futura) e profissional. Desfazer marca o registro, sem apagar. Executa-se e desfaz-se em plano aprovado ou concluído; desfazer uma unidade de plano concluído sozinho o reabre. A ordem dos registros é uma posição gravada pela aplicação, porque a D-04 proíbe coluna de identidade. |
| T-291 | **Cancelamento lido na mesma transação.** O total pago vem do contrato `PlanAccounts`. Se a conta ainda não foi aberta, a resposta é `PLAN_ACCOUNT_PENDING`. A conta cancelada: não conta como quitada; sai da lista geral; não aceita pagamento, estorno nem mudança de parcela (a nota fiscal ainda muda). Plano concluído também pode ser cancelado. O evento não leva o texto do motivo (S-10). |
| T-292 | **Aditivo com a lista inteira dos itens**, como o `PUT` do orçamento, e com a mesma regra do `PlanAccount` na prévia e no consumidor. Parcela não paga que fica zerada, sem pagamento, é cancelada. A parcela nova leva a forma da última, se nenhuma vier. Se um pagamento entrar entre o aditivo e o consumidor, o consumidor não falha: baixa as parcelas não pagas até o que já receberam, e a conta fica paga além do valor. |
| T-293 | **"Encerrar tratamento" mantém o valor.** Os itens pendentes são cancelados com a marca `keeps_value` e as parcelas ficam como estão (RN-PLA-023). Desfazer uma unidade de plano encerrado não o reabre, porque os itens cancelados continuam cancelados. |

## O que ficou de fora e por quê

- **Trocar o responsável de plano aprovado (RN-PLA-032):** hoje só no rascunho. Se o dono quiser essa troca no plano aprovado, ela precisa de rota própria e de um evento para a conta, que filtra a lista pelo responsável (T-287).
- **Lista geral com os planos cancelados:** hoje eles saem da lista, porque não estão em aberto, nem quitados, nem em atraso. Se o dono quiser um filtro "cancelados", entra na TP-6b.
- **Recibo e PDF do orçamento:** TP-5.
- **Telas:** TP-6b.

## Próximo passo

Integrar a TP-2, a TP-3, a TP-3b e a TP-4, nessa ordem, quando a janela A liberar. Depois, a TP-5 (PDF do orçamento e recibo do pagamento).

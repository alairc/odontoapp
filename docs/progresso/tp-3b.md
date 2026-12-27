# TP-3b — Lista geral de planos e contas

Etapa da Fase 7, criada com o ok do dono em 2026-12-26. Janela C, branch `feat/f7-tp-3b-lista-contas`, saída da TP-3 (`887c9c2`). Entrega o back-end da lista de planos e contas a receber, com filtros e totais (RN-FIN-023, D-052), que a TP-6b vai usar.

## Situação

- **Pronta na branch.** Verdes: suíte completa do back-end (1.948 testes), Larastan, lint, cobertura de RN (182/182) e arquitetura. `make mutate-quick` com os testes da lista: 84,39%. Sobram os casts das linhas do SQL, as constantes e as regras `nullable` da requisição.
- **Integração:** depois da TP-2 e da TP-3, quando a janela A liberar a `feat/fase-5-prontuario`.

## O que entrou

- **`GET /plan-accounts`**, com `plans.view`. Filtros pela query string, sempre aplicados juntos:
  - `status`: `open` (em aberto), `settled` (quitados) ou `overdue` (em atraso, RN-FIN-020);
  - período (`period=due` ou `paid`, com `from` e `to`, cada ponta opcional). Só datas, sem `period`, quer dizer vencimento;
    - por vencimento: contas com alguma parcela vencendo no período;
    - por pagamento: contas com pagamento não estornado no período;
  - `patient_id`, `number` (parte do nº do plano), `price_table_id` e `responsible_id`;
  - `q`: busca no nome do paciente e nos procedimentos do plano, sem acento nem caixa;
  - `page`: 25 por página, as aprovadas mais recentes primeiro.
- **Resposta:**
  - `data`: por conta, paciente, responsável e tabela com nome, data da aprovação, valor, pago, em aberto, em atraso, quitado, próximo vencimento e parcelas pagas de quantas;
  - `counts`: os cartões de situação (todos, em aberto, quitados, em atraso), contando o que passa nos outros filtros;
  - `totals`: totais do que passa em todos os filtros. Com período de pagamento, também o recebido no período (`received_cents`, D-052);
  - `meta`: página, tamanho e número de páginas.
- **Paciente removido:** as contas saem da lista e dos totais (RN-PAC-030). O consumidor `HideRemovedPatientAccounts` recebe `patients.patient_removed.v1` e marca as contas; nada é apagado.
- **Contrato novo do `TreatmentPlans`:** `PlanItemSearch`, que acha os planos aprovados com um procedimento que contém o texto.
- **Banco:** `2026_12_26_000790` acrescenta a tabela do plano (`price_table_id`, vinda do evento da aprovação) e a marca `patient_removed` em `receivables.plan_accounts`, com um índice para a ordem da lista.
- **Testes:**
  - `tests/Feature/Receivables/AccountListHttpTest.php` (11);
  - sonda de permissão para a rota nova;
  - 1 linha nova no `rn-required.txt`;
  - códigos de erro na seção "Receivables" de `docs/api/erros.md`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-287 | **Dados da lista sem ler outro schema.** O `Receivables` guarda o que filtra: número, paciente, responsável, tabela (do evento da aprovação) e a marca de paciente removido (do evento da remoção). Nome do paciente, procedimentos, nome do responsável e nome da tabela vêm pelos contratos (`ClinicPatients`, `PlanItemSearch`, `ClinicProfessionals`, `PriceTables`). A busca por texto considera até 500 pacientes e 500 planos encontrados; acima disso, o usuário precisa refinar o texto. Quando a TP-4 deixar mudar responsável ou itens de plano aprovado, o evento do aditivo precisa levar esses dados para a conta. |
| T-288 | **Uma consulta, paginação por página.** A lista é um único SQL constante, com cada filtro opcional por *binding* (S-03), somando parcelas e pagamentos não estornados. Usa página numerada, e não cursor como em pacientes, porque os totais e os cartões já contam tudo o que passa nos filtros. `received_cents` só aparece com período de pagamento. |

## O que ficou de fora e por quê

- **Telas e tipos do `api-client`:** TP-6b.
- **Planos ainda em orçamento na lista:** a lista é de contas, então só tem planos aprovados. Os orçamentos aparecem na ficha do paciente (TP-1).
- **Exportação e relatórios:** PRD-007 (relatórios).

## Próximo passo

Integrar a TP-2, a TP-3 e a TP-3b, nessa ordem, quando a janela A liberar. Depois, a TP-4 (execução, conclusão, aditivo e cancelamento com devolução).

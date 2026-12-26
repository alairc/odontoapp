# TP-1 — Orçamento no back-end

Etapa da Fase 7 (D-087, ordem da B12), janela C, branch `feat/f7-tp-1-orcamento`. Cria o módulo `TreatmentPlans` (schema `treatment`) com o orçamento: número, itens com dente e face, desconto, recusa e descarte.

## Situação

- **Pronta.** Testes do que mudou, Larastan, lint, cobertura de RN e arquitetura verdes; `make mutate-quick` com os testes da etapa: 88,80% (sobram casts do repositório, o `array_unique` da lista de nomes e a regra do responsável, que hoje só é consultada para `plans.edit_any` e `plans.delete_any`).
- Sem front: as telas são da TP-6, com o ok dos protótipos.

## O que entrou

- **Módulo `TreatmentPlans`:**
  - entra em `config/modules.php` com o schema `treatment`;
  - as 5 chaves `plans.*` saíram da lista planejada do `IdentityAccess` e foram para `TreatmentPlans\Contracts\Permissions`, com a mesma chave e o mesmo texto (T-079).
- **Agregado `TreatmentPlan`:**
  - nasce rascunho (RN-PLA-020), com número `AAAA-NNN` por clínica e ano no fuso da clínica (RN-PLA-006, CA-PLA-006);
  - itens copiados do catálogo (RN-PLA-010) e editáveis no plano;
  - quantidade de 1 a 99 e valor a partir de R$ 0,00 (RN-PLA-011);
  - dente FDI, região e face (RN-PLA-013, CA-PLA-004);
  - desconto em R$ ou % (RN-PLA-012, CA-PLA-001);
  - troca de tabela no rascunho (RN-PLA-015);
  - validade com a marca "vencido" (RN-PLA-026);
  - recusa com motivo opcional (RN-PLA-024) e descarte (RN-PLA-040).
- **Permissões:**
  - responsável sem `plans.change_responsible` (RN-PLA-002, RN-IAM-026);
  - troca de responsável auditada (RN-PLA-032);
  - `ResponsibleRule`, a primeira `ResourceRule` do projeto: o responsável com `plans.view` edita e descarta o próprio plano (RN-IAM-025, RN-PLA-031).
- **Rotas:**
  - `GET` e `POST /patients/{patient}/treatment-plans`;
  - `GET`, `PUT` e `DELETE /treatment-plans/{plan}`;
  - `POST /treatment-plans/{plan}/refusal`.
- **Banco:**
  - migrations `2026_12_25_000730` (schema) e `000740` (tabelas `plans`, `plan_items` e `plan_numbers`);
  - todas com `tenant_isolation`.
- **Testes:**
  - `tests/Feature/TreatmentPlans/TreatmentPlansHttpTest.php` (15) e `tests/Unit/TreatmentPlans/PlanValuesTest.php`;
  - sondas de permissão e de isolamento por rota;
  - 10 linhas novas no `rn-required.txt`;
  - códigos de erro na seção "TreatmentPlans" de `docs/api/erros.md`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-270 | Faces com 5 códigos: M, D, O, V e L. "O/I" e "L/P" são uma face só cada, então a API aceita I como O e P como L, e devolve sempre o código canônico. Dentes saem em ordem crescente, sem repetição. Face só com dente; dentes e região não vão juntos. |
| T-271 | O `PUT` do rascunho substitui as observações, o desconto e a lista de itens. Responsável, tabela, data e validade, se omitidos, ficam como estão. Item existente vai por `id` e item novo por `procedure_id` (oferecido pela tabela do plano). Descrição, valor ou quantidade omitidos ficam com o que o item tem, ou com o que o catálogo dá ao item novo. Texto em branco chega como nulo (Laravel) e conta como omitido. `id` repetido é `PLAN_ITEM_REPEATED`; `id` que não é do plano é `PLAN_ITEM_NOT_FOUND`. |
| T-272 | Limites técnicos: até 100 itens por plano e validade de 1 a 365 dias. O desconto em % vai em centésimos (1050 = 10,5%), como o reajuste do Catalog (T-260). Em R$, não passa da soma dos itens (`DISCOUNT_EXCEEDS_SUBTOTAL`). Desconto 0 conta como sem desconto. |
| T-273 | Descartar é situação `discarded`, sem apagar a linha (o número fica gasto): o plano some das listas e responde 404. O recusado continua na lista do paciente com itens e valores. Os itens ficam em tabela própria, regravados a cada `save` enquanto o plano é rascunho; a TP-4 vai marcar a execução por unidade neles. |
| T-274 | O número usa o ano da criação no fuso da clínica, não o da data do plano. A data do plano é qualquer data válida, com padrão hoje no fuso da clínica; nenhuma RN limita data futura ou passada. |
| T-275 | Responsável na criação, sem `plans.change_responsible`: Profissional fica com ele mesmo, e escolher outro dá 403. Colaborador recebe 403 nomeando `plans.change_responsible` (RN-IAM-026). Com a chave, quem não é Profissional precisa escolher (`PLAN_RESPONSIBLE_REQUIRED`). O rascunho mantém o responsável mesmo que ele tenha sido removido depois; só um novo responsável é validado. |
| T-276 | Valores na API em centavos com sufixo `_cents` (`subtotal_cents`, `discount_cents`, `total_cents`, `unit_price_cents`), como no Catalog. A tela da TP-6 usa o `GET /procedures?table_id=` do Catalog para escolher os itens e para "atualizar os valores pela nova tabela" (RN-PLA-015); não há rota nova para isso. |

## O que ficou de fora e por quê

- **Aprovação, parcelas e o módulo `Receivables`:** TP-2. O plano ainda não tem a situação "aprovado" nem publica eventos.
- **Lista geral de planos com filtros (RN-FIN-023):** TP-3 e TP-6. Por enquanto só existe a lista por paciente.
- **PDF do orçamento (RN-PLA-022):** TP-5. A validade já está guardada.
- **Remoção de paciente com plano (RN-PAC-031):** depende do `Receivables` (B11). Hoje os planos de paciente removido respondem 404, como as receitas.
- **Tipos do `api-client`:** entram na TP-6, junto com a tela.

## Próximo passo

TP-2: aprovação com condições de pagamento (RN-PLA-021, RN-FIN-001 a 006), evento `TreatmentPlanApproved` V1 pelo outbox e o módulo `Receivables` gerando as parcelas com `InboxGuard` (CA-FIN-001 a 004, 006).

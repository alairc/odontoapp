# TP-6a — Telas do orçamento

Janela B, branch `feat/f7-tp-6a-telas-orcamento`, saída da `feat/fase-5-prontuario` em `425d76c`. Dividida da TP-6 com o ok do dono do produto em 2026-12-26. Telas aprovadas por ele no mesmo dia, a partir dos protótipos FichaPaciente (aba Planos) e PlanoTratamento (etapa "Orçamento"); a janela de procedimento não tem protótipo detalhado e foi proposta e aceita. Só front, sobre o back-end da TP-1.

## Situação

- **Pronta.** Espera na branch o fim do congelamento da integração (PLANO §6).
- `make front-test`: lint e tsc verdes; 464 testes, 461 passando. Os 3 que falharam são da agenda (`AgendaEntryForm`, `AgendaPage`, `AgendaSideBySide`), sob carga de 19 com o `make ci` da janela A rodando; sozinhos passam, 52 de 52. A TP-6a não toca na agenda.

## O que entrou

- **`api-client`:** tipos `TreatmentPlan`, `TreatmentPlanItem`, `TreatmentPlanInput`, `TreatmentPlanItemInput`, `TreatmentPlanStatus`, `PlanDiscount`, `PlanFace` e `PlanRegion`; rotas `GET`/`POST /patients/{patient}/treatment-plans`, `GET`/`PUT`/`DELETE /treatment-plans/{plan}` e `POST /treatment-plans/{plan}/refusal`.
- **`app/src/plans.ts`:**
  - chaves e caminho `/pacientes/$patientId/planos/$planId`;
  - `usePatientPlans` e `usePlan`;
  - rótulos de região e faces;
  - FDI igual ao `ToothSelection::isTooth`;
  - desconto calculado como o servidor (meio centavo para cima, RN-PLA-012);
  - percentual em centésimos (T-272) e a data da validade.
- **Ficha do paciente:**
  - aba **Planos** entre "Receitas e atestados" e "Dados", com `plans.view`;
  - quem tem `plans.view` sem `clinical.view` vê só Planos e Dados;
  - `?aba=planos` abre a aba (é a volta do plano);
  - paciente excluído vê só o aviso.
- **`PlansTab`:**
  - cartões "Orçamento #N" com "Criado em … · responsável · tabela", valor e etiqueta: Orçamento, Vencido (RN-PLA-026) ou Recusado (RN-PLA-024);
  - "Abrir";
  - "+ Novo plano" abre "Novo orçamento": responsável só com `plans.change_responsible` (RN-PLA-002); tabela sugerida é a do paciente, senão a Particular (RN-PLA-003); ao criar, abre o plano.
- **`PlanPage`:**
  - título com o selo Rascunho ou "Recusado pelo paciente", e Vencido;
  - etapas Orçamento, Aprovação e Tratamento, só a primeira ativa;
  - responsável (seletor só com `plans.change_responsible`);
  - itens com marca (dente, BT, região), "Dente 26 · face O/I · 1 × R$ 280,00", total, Editar e Remover;
  - "+ Adicionar procedimento" e Observação (até 1.000);
  - Resumo: tabela, data, validade com "Válido até", desconto (sem, R$ ou %), subtotal, desconto e "Valor do plano";
  - troca de tabela avisa e oferece "Usar R$ X" por item e "Atualizar todos os valores"; item sem preço na nova tabela avisa (RN-PLA-015);
  - barra de salvar com "Salvar orçamento" e "Descartar alterações";
  - "Paciente recusou" com motivo opcional;
  - "Excluir orçamento" é o descarte, que volta para a aba Planos;
  - recusado ou sem `may_edit`: só leitura.
- **`PlanItemDialog`:**
  - procedimento entre os ativos com preço na tabela do plano, com busca;
  - descrição e valor copiados e editáveis (RN-PLA-010);
  - onde: sem dente, dentes (FDI, separados por vírgula) com faces opcionais, ou região;
  - quantidade de 1 a 99 e valor;
  - todos os erros de uma vez.
- **Testes:** `PlansTab.test.tsx` (7), `PlanPage.test.tsx` (16), `plans.test.ts` (6) e fixtures em `routes/planFixtures.ts`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-240 | O plano abre numa página própria, `/pacientes/$patientId/planos/$planId`, como no protótipo (caminho "Mariana Lopes › Planos"); a volta usa `?aba=planos` na ficha. A ficha mostra as abas a quem tem `clinical.view` **ou** `plans.view`; a recepção sem `clinical.view` vê Planos e Dados. "+ Novo plano" aparece com `plans.create` para profissional, ou para quem tem `plans.change_responsible` (colaborador sem a chave recebe 403, RN-IAM-026). A criação passa por uma janela com responsável e tabela (sugestão: a do paciente, RN-PLA-003). |
| T-241 | Tudo da página é salvo de uma vez num `PUT` (T-271), com barra de salvar. O resumo é recalculado na tela com o arredondamento do servidor; o que vale é a resposta. Responsável e tabela só vão no corpo quando mudam (o rascunho mantém a tabela mesmo inativada). Recusar e excluir ficam desabilitados com alterações não salvas, para não perder nem gravar sem querer. |
| T-242 | A janela de procedimento oferece só procedimentos ativos com preço na tabela do plano (é o que o servidor aceita, `PLAN_ITEM_PROCEDURE_INVALID`); por isso não há "sem preço, R$ 0,00 editável", como dizia a proposta. Dentes são digitados ("26, 27"), conferidos na tela com a regra do servidor; face só com dente. O procedimento de um item salvo não muda (vai por `id`, T-271): para trocar, remove e adiciona. |

## Como verificar

`make front-test`, ou `make front-vitest f="app/src/routes/PlansTab.test.tsx app/src/routes/PlanPage.test.tsx app/src/plans.test.ts"`.

## O que ficou de fora e por quê

- **TP-6b**, que depende da TP-2 a TP-5: aprovar e parcelas, PDF do orçamento, tratamento e pagamentos, PlanoAcoes (aditivo, cancelamento, estorno), a página geral "Planos e contas a receber" (PlanosLista) e o cartão do plano no resumo da ficha.
- **Aviso ao sair da página com alterações não salvas:** o app ainda não tem esse aviso em nenhuma tela.
- **Número de planos ao lado da aba:** as outras abas também não mostram.

## Próximo passo

Integrar quando o congelamento acabar: marcar "Integrando", trazer a integração, rodar `make front-test`, registrar no `PROGRESS.md` (T-240 a T-242) e fazer o merge.

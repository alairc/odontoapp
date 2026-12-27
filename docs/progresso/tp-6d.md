# TP-6d — Lista "Planos e contas a receber"

Janela A, branch `feat/f7-tp-6d-lista-planos`, saída da `feat/fase-5-prontuario` em `3f7de6e`. Só front, sobre o `GET /plan-accounts` da TP-3b. Protótipo PlanosLista, com o ok do dono do produto em 2026-12-27: só planos aprovados em vigor e sem o botão "Novo plano".

## O que entrou

- **Tela `/planos`** (`routes/PlansPage.tsx`, RN-FIN-023, D-052):
  - filtros sempre visíveis: busca por paciente ou procedimento, paciente, nº do plano, dentista responsável, tabela e período por vencimento ou pagamento (mês atual, os dois anteriores ou personalizado);
  - etiquetas dos filtros aplicados, removíveis uma a uma, e "Limpar filtros";
  - cartões Em aberto (o inicial), Em atraso, Quitados e Todos, que seguem os filtros;
  - cada plano numa linha: paciente, número, responsável, tabela, pago com barra, valor principal, situação e "Receber" ou "Abrir", que levam à página do plano;
  - total do que passa nos filtros; com período de pagamento, o recebido no período;
  - 25 por página, com "Anterior" e "Próxima".
- **Menu:** item "Planos", só para quem tem `plans.view` (RN-PLA-005).
- **`planAccounts.ts`:** filtros, períodos e a consulta.
- **`api-client`:** `PlanAccountFilters`, `PlanAccountStatus`, `PlanAccountSummary`, `PlanAccountPage` e a rota `/plan-accounts`.
- **Testes:** `PlansPage.test.tsx` (10), `planAccounts.test.ts` (3) e 1 em `AppShell.test.tsx`.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-330 | **Cartões e lista são duas consultas.** Os totais do servidor seguem a situação escolhida (T-288). Os valores dos cartões vêm de uma consulta sem situação, com os mesmos filtros. A página anterior fica na tela enquanto a próxima chega. |
| T-331 | **Diferenças do protótipo, pelo que o servidor devolve.** O filtro Paciente é uma busca (a partir de 3 letras), não uma lista fechada. Com período de vencimento, a linha e o total mostram "Falta pagar" do plano, não o valor que vence no período. O filtro de vencimento conta parcela paga ou não, e o texto de ajuda diz isso. A etiqueta diz "Em atraso", sem o número de parcelas. O quitado mostra quantas parcelas foram pagas, não a data em que quitou. |
| T-332 | **Menu por permissão.** `NAV_ITEMS` aceita `permission`; o item aparece quando `GET /me/permissions` traz a chave. O servidor continua decidindo: sem a chave, `/planos` mostra a recusa dele. "Receber" só aparece com `payments.manage`. |

## Como verificar

`make front-test`, ou só a etapa:

`make front-vitest f="app/src/routes/PlansPage.test.tsx app/src/planAccounts.test.ts app/src/routes/AppShell.test.tsx"`

## O que ficou de fora e por quê

- **Valor que vence no período, número de parcelas atrasadas e data da quitação:** o `GET /plan-accounts` não devolve. Fica como proposta de etapa no back-end.
- **Responsável que não atende mais:** não aparece no filtro, porque `GET /professionals` só traz os ativos. Os planos dele aparecem na lista.
- **Filtros ao voltar de um plano:** a lista recomeça em "Em aberto", como na lista de pacientes.
- **Conferência no navegador e e2e:** não feitas nesta etapa; a tela só foi testada em jsdom. O `make e2e` reconstrói a imagem do front, que é compartilhada com o `make ci` da C-5 em andamento.
- **Cartão do plano no resumo da ficha:** segue como proposta (TP-6b).

## Próximo passo

TP-7 (`make ci` completo da fase 7), depois da C-5. Antes dela, conferir `/planos` no navegador em 1366 e 1920 px e no celular.

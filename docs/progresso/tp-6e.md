# TP-6e — Valores da lista de planos

Janela A, branch `feat/f7-tp-6e-valores-lista`, saída da `feat/fase-5-prontuario` em `1b323ec`. Etapa criada com o ok do dono do produto em 2026-12-27, para a tela `/planos` mostrar três informações do protótipo PlanosLista que o servidor não devolvia (T-331).

## O que entrou

- **`GET /plan-accounts`** (RN-FIN-023, D-052), sem migration e sem filtro novo:
  - `due_cents`, em cada plano e nos totais: o que falta pagar das parcelas que vencem no período. Só com período de vencimento; nos outros casos, nulo;
  - `overdue_installments`: quantas parcelas estão em atraso (RN-FIN-020);
  - `settled_on`: o dia do último pagamento não estornado, só enquanto o plano está quitado (RN-FIN-021).
- **Tela `/planos`:** "Vence no período" na linha e no total, "2 em atraso" na etiqueta e "Quitado em 12/08/2026".
- **Testes:** 3 novos em `AccountListHttpTest.php` e 2 em `PlansPage.test.tsx`; os existentes conferem os campos novos.

## Decisão técnica

| ID | Decisão |
|---|---|
| T-333 | **Saldo, não valor cheio.** `due_cents` soma o saldo das parcelas do período: a paga conta zero e a paga em parte conta o que falta. O filtro não mudou: o plano com parcela já paga no período continua na lista, com "Vence no período R$ 0,00". A data da quitação é a do pagamento mais recente, não a do dia em que ele foi registrado. Plano quitado sem pagamento mostra "Tudo pago". |

## Como verificar

- `make test f="tests/Feature/Receivables/AccountListHttpTest.php"`
- `make front-vitest f="app/src/routes/PlansPage.test.tsx"`
- `make e2e`: 18 testes verdes, sem teste próprio de `/planos`.

No navegador (Chromium, imagem de produção, API simulada, teste temporário não versionado): `/planos` conferida em 1366, 1920 e 390 px, com e sem período de vencimento; sem rolagem lateral nem erro no console. `mutate-quick`: 85,63%; nos campos novos só sobreviveram conversões de tipo.

## O que ficou de fora e por quê

- **Datas da linha com período:** o protótipo lista as datas dos vencimentos ou dos pagamentos do período ("Vence em…", "Pago em…"). A tela segue com o próximo vencimento, o início do atraso ou a quitação. Não estava no pedido da etapa.
- **Filtro de vencimento só com parcela em aberto:** é o que o protótipo faz; o servidor conta também a parcela paga, desde a TP-3b. Mudar é decisão do dono do produto.

## Próximo passo

TP-7 (`make ci` completo da fase 7), depois da C-5, que espera a P-5.

Visto de passagem, fora da etapa: no menu lateral, "Buscar paciente" e "Ctrl K" quebram em duas linhas.

# TP-6f — Filtro de vencimento só com parcela em aberto

Janela A, branch `feat/f7-tp-6f-filtro-vencimento`, saída da `feat/fase-5-prontuario` em `079ed40`. Decisão do dono do produto em 2026-12-27 (D-091): seguir o protótipo PlanosLista.

## O que entrou

- **`GET /plan-accounts`** com período de vencimento: só planos com alguma parcela do período ainda com saldo, inclusive as vencidas (RN-FIN-023). Parcela paga em parte conta; pagamento estornado faz a parcela voltar. Cartões e totais seguem a mesma regra. Sem migration e sem campo novo.
- **Tela `/planos`:** o texto de ajuda do filtro diz a regra nova.
- **Consequência:** com período de vencimento, o cartão "Quitados" fica em zero, porque plano quitado não tem parcela em aberto. É assim no protótipo.

Substitui o que a T-331 e a T-333 dizem sobre o filtro contar parcela paga.

## Como verificar

- `make test f="tests/Feature/Receivables"`: 36 testes verdes.
- `make lint`, `make stan` e `make rn-coverage`: verdes.
- `make front-test`: verde com a máquina livre. Com a C-5 rodando, 5 testes falharam por tempo de espera, também em telas que a etapa não toca; `make front-vitest f="--maxWorkers=3"` evita isso.
- `make mutate-quick f="tests/Feature/Receivables/AccountListHttpTest.php"`: 84,75%, sem sobrevivente na regra do filtro.

Integrada depois do fechamento da fase 7: o `make ci` da C-5 e da TP-7 (`079ed40`) não a cobre. O da PR da fase 7 cobre.

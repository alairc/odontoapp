# ADR-0019 — Mutação só do que mudou no `make ci`

- **Status:** Aceito
- **Data:** 2026-12-28
- **Substitui:** no ADR-0003, o alcance do gate de mutação (Decisão, item 7) e a regra de que o GitHub roda o mesmo alvo (Conformidade); no ADR-0005, a regra de que o GitHub roda `make ci` (Conformidade). O resto dos dois continua valendo.
- **RNs relacionadas:** nenhuma

## Contexto

O `make ci` da PR das fases 6 e 7 levou 4 h 28 min. A mutação do sistema inteiro tomou 4 h 11 min; todos os testes, a cobertura, a análise estática, o front e o E2E, cerca de 17 min. A mutação refaz a conta em todas as classes com `mutates()`, mesmo nas que não mudaram, e cresce a cada módulo. No GitHub, o limite era de 30 min.

O dono do produto decidiu que essa espera é inviável (D-092).

## Decisão

1. **`make ci`** fecha fase e PR. Roda todos os testes e gates, com mutação só das classes alteradas, ou declaradas por testes alterados, desde o último verde. O mínimo continua 80%.
2. **Último verde:** `refs/ci/last-green`. Sem ele na branch, vale o ponto em que ela saiu da `origin/main`.
3. **`make ci-tests`** é o `make ci` sem mutação. É o que o GitHub roda. Não conta como verde para o item 2.
4. **`make ci-full`** faz a mutação do sistema inteiro. Não trava entrega: roda quando o dono do produto pedir, como antes de ir para produção.
5. O `make ci-changed` (D-089) deixa de existir: virou o `make ci`.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Manter a mutação completa no fim de fase e na PR | Mais de 4 horas por entrega, e crescendo |
| Tirar a mutação de vez | O código novo perderia a prova de que os testes percebem um erro |
| Baixar o mínimo de 80% | Não reduz o tempo e enfraquece o gate |

## Consequências

- **Positivas:** o tempo depende do tamanho da mudança, e não do sistema.
- **Negativas:** se uma mudança enfraquecer a proteção de uma classe que ninguém tocou, só o `make ci-full` percebe. Todos os testes continuam rodando sempre.
- **Obrigatório:** o `make ci` roda antes do push de uma PR, porque o GitHub não confere a mutação.

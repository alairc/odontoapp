# ADR-0018 — Painel e relatórios lidos por contrato, sem projeção

- **Status:** Aceito
- **Data:** 2026-12-27
- **Substitui:** só para o módulo `Reporting`, a regra do ADR-0001 de que leituras cruzadas viram projeções locais (Decisão, item 5) e a consequência de que os relatórios dependem de read models em `reporting`. O resto do ADR-0001 continua valendo.
- **RNs relacionadas:** RN-REL-001 a RN-REL-026, RN-FIN-020 a RN-FIN-023, RN-AGE-035, RN-PLA-014

## Contexto

O ADR-0001 e o PRD-007 previam que o `Reporting` teria uma cópia dos dados dos outros módulos, alimentada por eventos. Com os módulos prontos, três fatos pesam contra (D-090):

- **Faltam eventos.** Criar um agendamento, marcar ou desfazer um item realizado e mudar o vencimento de uma parcela não publicam evento. O evento do aditivo traz só o total, sem as parcelas. Os eventos de paciente não trazem o convênio nem o dentista de referência.
- **A conta seria feita duas vezes.** Saldo, atraso, pagamento parcial e aditivo são regras do `Receivables`. A projeção repetiria essas regras, e o painel poderia divergir da tela `/planos` (CA-REL-003).
- **Cada número tem um dono.** Todo indicador e todo relatório sai de um módulo principal. Os outros entram só com nomes ou com os itens realizados.

O projeto já lê outros módulos por contrato em casos parecidos (T-068, T-155, T-287).

## Decisão

1. **Consulta por contrato.** O `Reporting` lê os dados por interfaces só de leitura nos `Contracts` do módulo dono, na hora do pedido. Não há projeção nem consumidor de evento para os números.
2. **A regra fica no dono.** O módulo dono filtra, soma e ordena no próprio schema, com as próprias regras. O contrato devolve totais ou linhas prontas. O `Reporting` não refaz conta de parcela nem de status.
3. **O `Reporting` só junta.** Ele confere a permissão, chama os contratos, completa as linhas com nomes em lote (nunca um pedido por linha) e monta a tela, o PDF e o CSV.
4. **Sem `JOIN` entre schemas.** Continua valendo o ADR-0001: nenhum módulo lê o schema do outro, e a visão `SQL` entre schemas também é proibida.
5. **Schema próprio só para o que é dele.** O schema `reporting` guarda os filtros salvos, com `clinic_id` e RLS (ADR-0004). Os relatórios gerados saem da auditoria (RN-REL-026).
6. **Permissão no caso de uso.** O caso de uso do `Reporting` chama o `Authorizer` (ADR-0015). Quando o usuário só pode ver os próprios números (RN-REL-003), o recorte por profissional vai no pedido ao contrato, e não é feito depois sobre o resultado.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Projeção por eventos, como previa o ADR-0001 | Cerca de 5 eventos novos ou em versão nova, cópia das parcelas e das regras do `Receivables`, rotina para refazer a cópia e segundos de atraso em relação às telas |
| `JOIN` ou visão SQL entre schemas | Quebra a fronteira dos módulos, que é a base do ADR-0001 |
| Relatórios dentro de cada módulo, sem `Reporting` | Repete PDF, CSV, auditoria e filtros salvos em quatro módulos; o painel continuaria precisando de alguém que junte |

## Consequências

- Positivas: o painel e a `/planos` mostram sempre o mesmo número; nenhum evento novo; nada para refazer quando uma regra muda.
- Negativas: o painel faz algumas consultas a cada abertura, e o módulo dono ganha contratos que só servem aos relatórios. Um número pesado demais pode virar projeção depois, com um ADR novo, sem mudar a tela.
- Obrigatório: contrato de relatório é só de leitura, tem limite de linhas e devolve os nomes em lote.
- Os eventos V1 já publicados continuam: servem a outros consumidores, como o `Notifications`.

## Conformidade

- Os testes de arquitetura do ADR-0001 já cobrem a fronteira: o `Reporting` entra em `config/modules.php` e só pode usar os `Contracts` dos outros módulos.
- Teste de integração do CA-REL-003: os totais do painel batem com os do `Receivables` para os mesmos dados.
- Teste de feature da RN-REL-003: Profissional sem `reports.financial` não recebe número de outro responsável.

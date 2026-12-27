# PRD-007 — Painel inicial e relatórios

Módulo: `Reporting`. Sigla: `RN-REL`.

Todos os números são lidos na hora, por **contratos** de leitura do módulo dono de cada dado, nunca por `JOIN` entre schemas ([ADR-0018](../adr/0018-relatorios-lidos-por-contrato.md), D-090).

## 1. Painel inicial (Home)

### 1.1 Hoje

| Indicador | Cálculo no legado | Problema |
|---|---|---|
| Atendimentos hoje | Registros da agenda com data de hoje (qualquer tipo e status) | Conta compromissos, bloqueios e cancelados |
| Atendimentos que faltaram hoje | Fixo em 0 | Nunca implementado |
| Pacientes para retorno (6 meses) | Pacientes com algum agendamento confirmado há ≥ 6 meses | Clínica 1 fixa; conta quem já voltou |
| Recebido no mês | Σ parcelas pagas com data de pagamento no mês atual | — |
| Receber hoje | Σ parcelas não pagas vencendo hoje | — |
| Inadimplentes | Σ parcelas não pagas vencidas | — |
| Atendimentos do dia por dentista | Contagem por dentista, com link para a agenda | Não filtra a clínica |

### 1.2 Regras

| ID | Regra | Status |
|---|---|---|
| RN-REL-001 | O painel mostra, para a clínica e o dia (no fuso da clínica): **atendimentos do dia** (só tipo atendimento, sem cancelados; quem faltou conta), **faltas do dia** (status Faltou), **pacientes para retorno** (quantidade da RN-REL-022 com N = 6), **recebido no mês** (RN-REL-004, do dia 1º até hoje), **a receber hoje** (saldo das parcelas que vencem hoje, sem as vencidas), **total em atraso** (saldo das parcelas da RN-FIN-020, com o número de parcelas e de pacientes) e **atendimentos do dia por profissional** (todos os que têm atendimento hoje, inclusive removidos). Atualiza ao abrir e pelo botão "Atualizar". Fica em `/painel`, segundo item do menu; a página inicial continua sendo a agenda (D-069). | Corrigida + Ajustada (D-090) |
| RN-REL-002 | Indicadores financeiros do painel e os relatórios de inadimplentes e de recebimentos exigem `reports.financial`, com a exceção da RN-REL-003; os demais relatórios exigem `reports.view` (ambas concedidas a todos por padrão). Os números da agenda no painel não exigem chave; o link para a lista de retorno só aparece com `reports.view`. | Nova + Ajustada (D-090) |
| RN-REL-003 | **Números financeiros:** quem tem `reports.financial` vê a clínica inteira, com filtro por profissional; o **Profissional sem a chave vê só os próprios** (planos em que é o responsável); o Colaborador sem a chave não vê nenhum. **Números da agenda:** todos veem a clínica inteira. O Profissional abre sempre em "Só os meus" e troca para "Clínica inteira" quando pode. Esta regra não muda a lista de planos (RN-FIN-023), que segue `plans.view`. | Nova (D-090) |
| RN-REL-004 | **Recebido** no período = soma dos pagamentos não estornados com data no período, inclusive de plano cancelado depois e de paciente removido. As **devoluções** (RN-PLA-041) aparecem à parte, pela data da devolução, e não são descontadas. Por isso o total pode ser maior que o da lista de planos, que não mostra cancelados; a tela avisa. | Nova (D-090) |
| RN-REL-005 | O painel mostra também o que **vence nos próximos 7 dias** e a **comparação do recebido com o mesmo trecho do mês anterior** (do dia 1º ao mesmo dia; se o mês anterior for mais curto, até o último dia dele). Seguem a RN-REL-003. | Nova (D-090, P-15) |

## 2. Relatórios

### 2.1 Hoje (todos geram PDF para download)

| Relatório | Filtros | Colunas |
|---|---|---|
| **Inadimplentes** | Responsável, tipo (Particular/Convênio). Os filtros de vencimento existem na tela, mas estão desligados no código | Nome, CPF, celular, tipo, responsável, valor vencido; detalhe por parcela vencida |
| **Aniversariantes** | Mês, responsável, tipo | Nome, aniversário, CPF, celular, tipo, responsável. Só pacientes **que têm plano** |
| **Pacientes para retorno** | Última consulta há 1 a 6 meses, profissional | Nome, celular, responsável, data da última consulta |
| **Pacientes atendidos** | Período, profissional, tipo | Nome, CPF, celular, tipo, responsável, última consulta, procedimentos do último plano |

### 2.2 Regras

| ID | Regra | Status |
|---|---|---|
| RN-REL-010 | Todos os relatórios podem ser vistos na tela (50 linhas por página, com os totais do relatório inteiro), **impressos**, exportados em **PDF** (A4, com nome e logotipo da clínica, título, quem gerou, data/hora no fuso da clínica e filtros usados) e em **CSV**. A impressão usa o mesmo PDF, em retrato ou paisagem. O PDF vai até 1.000 linhas; acima disso, o sistema pede para filtrar mais ou usar o CSV, que vai até 10.000. | Mantida (PDF) + Nova (tela, impressão, CSV, cabeçalho; D-051) + Ajustada (limites; D-090) |
| RN-REL-011 | **CPF nos relatórios:** sai **mascarado** nos inadimplentes e não aparece nos demais, também no CSV. O celular aparece em todos, menos em recebimentos. | Nova (LGPD, D-090) |
| RN-REL-012 | O **CSV** usa `;` como separador, UTF-8 com BOM, datas `dd/mm/aaaa` e valores com vírgula. Texto que começa com `=`, `+`, `-` ou `@` é neutralizado, para a planilha não o executar como fórmula. | Nova (D-090) |
| RN-REL-020 | **Inadimplentes**: pacientes com parcela em atraso (RN-FIN-020), uma linha por plano com o valor total vencido, subtotal por paciente e total geral, e o detalhe das parcelas em atraso (número, vencimento, dias de atraso, saldo e forma prevista). Filtros: responsável pelo plano, tabela de preço do plano e intervalo de vencimento, que só recorta as parcelas em atraso. Maior atraso primeiro. Planos cancelados e pacientes removidos ficam de fora. | Mantida + Corrigida (filtro de vencimento ativado) + Ajustada (D-090) |
| RN-REL-021 | **Aniversariantes**: **todos** os pacientes ativos com data de nascimento, com ou sem plano, que fazem aniversário no mês ou no intervalo de dias escolhido, que pode virar o ano. Quem nasceu em 29/02 aparece em 28/02 nos anos não bissextos. Filtros: dentista de referência (RN-PAC-009) e tipo (Particular ou a tabela do convênio, RN-PAC-008). Colunas: nome, dia e mês, idade que completa, celular, convênio e dentista de referência; menor de 18 anos mostra o nome do responsável legal. | Corrigida (D-090) |
| RN-REL-022 | **Pacientes para retorno**: pacientes ativos cujo **último** atendimento realizado foi há N meses de calendário ou mais (N de 1 a 24, padrão 6; no fuso da clínica) e que **não têm** agendamento futuro ativo. Quem nunca foi atendido não entra. Filtro pelo profissional do último atendimento; o mais recente primeiro. | Corrigida (B-06) + Ajustada (D-090) |
| RN-REL-023 | **Pacientes atendidos**: pacientes com agendamento no status Atendido (RN-AGE-035) no período (obrigatório, até 12 meses), com filtro opcional por profissional. Uma linha por paciente e profissional: número de atendimentos, data do último e os itens de plano realizados **dentro do período por aquele profissional** (RN-PLA-014), mostrados só a quem tem `plans.view`. Paciente sem plano entra, sem itens. | Mantida + Corrigida (D-049) + Ajustada (D-090) |
| RN-REL-024 | **Recebimentos por período**: pagamentos da RN-REL-004, com data, paciente, plano, parcela, forma, responsável e valor; filtros por período do pagamento, forma e responsável pelo plano; resumo por forma e por responsável, e as devoluções à parte. **Produção por profissional** e **taxa de faltas** ficam no roadmap. | Nova (D-090) |
| RN-REL-025 | Cada relatório gerado (tela, PDF, impressão ou CSV) fica na auditoria: quem, qual relatório, formato, filtros e quantidade de linhas, **sem nome de paciente**. Mudar de página não grava de novo. O painel, que só mostra somas, não entra. | Nova (LGPD) + Ajustada (D-090) |
| RN-REL-026 | Cada usuário pode **salvar filtros** com um nome (de 3 a 60 caracteres, único por usuário e relatório; até 20 por usuário), renomear, atualizar e excluir. O filtro guarda datas fixas ou um período relativo ("mês atual", "mês anterior", "últimos 30 dias") e a orientação da folha. Se o profissional ou a tabela do filtro não existir mais, ele abre com um aviso, sem aquele critério. O usuário vê também os 10 últimos relatórios diferentes que **ele mesmo** gerou nos últimos 30 dias (tirados da auditoria da RN-REL-025). Um clique gera de novo com os mesmos filtros, sempre respeitando a permissão atual (RN-REL-002). Filtros salvos e recentes são pessoais. | Nova (D-051) + Ajustada (D-090) |

## 3. Critérios de aceite

- CA-REL-001: paciente com atendimento há 7 meses e outro há 1 mês **não** aparece em "retorno 6 meses".
- CA-REL-002: atendimento cancelado hoje não conta em "atendimentos do dia"; marcado como falta conta em "faltas do dia".
- CA-REL-003: os totais financeiros do painel batem com a soma das parcelas no módulo financeiro (teste de integração do contrato, ADR-0018).
- CA-REL-004: Profissional sem `reports.financial` vê no painel só os números dos planos em que é responsável; Colaborador sem a chave não vê número financeiro nenhum.
- CA-REL-005: pagamento de um plano cancelado depois conta em "recebido no mês"; a devolução aparece à parte, na data dela, sem descontar.
- CA-REL-006: paciente sem plano que faz aniversário no mês aparece em aniversariantes; intervalo de 20/12 a 10/01 funciona.
- CA-REL-007: em 27/12, com N = 6, entra em retorno quem teve o último atendimento em 27/06, e não quem teve em 28/06.
- CA-REL-008: célula de texto que começa com `=` sai no CSV sem ser executada como fórmula.
- CA-REL-009: a auditoria de um relatório gerado tem os filtros e a quantidade de linhas, e nenhum nome de paciente.

## 4. Questões em aberto

Nenhuma. Respondidas pela D-090:

- ~~Q-REL-01~~: sim, todos os pacientes ativos, com ou sem plano (RN-REL-021).
- ~~Q-REL-02~~: com `reports.financial`, a clínica inteira; Profissional sem a chave vê só os próprios números (RN-REL-003).
- ~~Q-REL-03~~: na v1, só recebimentos por período (RN-REL-024). Taxa de faltas e produção por profissional ficam no roadmap.

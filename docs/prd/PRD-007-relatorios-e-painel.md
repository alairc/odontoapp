# PRD-007 — Painel inicial e relatórios

Módulo: `Reporting`. Sigla: `RN-REL`.

Todos os números vêm de **projeções** (read models) alimentadas por eventos dos outros módulos, nunca de `JOIN` entre schemas.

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
| RN-REL-001 | O painel mostra, para a clínica e o dia (no fuso da clínica): **atendimentos do dia** (só tipo atendimento, sem cancelados), **faltas do dia**, **pacientes para retorno**, **recebido no mês**, **a receber hoje**, **total em atraso**, e **atendimentos do dia por profissional**. | Corrigida |
| RN-REL-002 | Indicadores financeiros do painel e o relatório de inadimplentes exigem `reports.financial`; os demais relatórios exigem `reports.view` (ambas concedidas a todos por padrão). | Nova |
| RN-REL-003 | Profissional vê, por padrão, os próprios números; quem tem permissão para a clínica inteira vê tudo, com filtro por profissional. | Nova — **Em aberto** (Q-REL-02) |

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
| RN-REL-010 | Todos os relatórios podem ser vistos na tela, **impressos**, exportados em **PDF** (com cabeçalho da clínica, quem gerou, data/hora e filtros usados) e em **CSV**. A impressão usa o mesmo layout do PDF, em retrato ou paisagem. | Mantida (PDF) + Nova (tela, impressão, CSV, cabeçalho; D-051) |
| RN-REL-020 | **Inadimplentes**: pacientes com parcela em atraso (RN-FIN-020), com valor total vencido por plano e o detalhe das parcelas; filtros: responsável, tabela de preço, intervalo de vencimento. | Mantida + Corrigida (filtro de vencimento ativado) |
| RN-REL-021 | **Aniversariantes**: pacientes ativos que fazem aniversário no mês (ou intervalo de dias) escolhido, com celular para contato; filtros: responsável e tipo. **Todos** os pacientes, não só os que têm plano. | Corrigida — **Em aberto** (Q-REL-01) |
| RN-REL-022 | **Pacientes para retorno**: pacientes cujo **último** atendimento realizado foi há N meses ou mais (N de 1 a 24, padrão 6) e que **não têm** agendamento futuro ativo; filtro por profissional. | Corrigida (B-06) |
| RN-REL-023 | **Pacientes atendidos**: pacientes com agendamento no status Atendido (RN-AGE-035) no período, por profissional, com data do último atendimento e os itens de plano marcados como realizados (RN-PLA-014). | Mantida + Corrigida (D-049) |
| RN-REL-024 | Novos relatórios desejáveis: **recebimentos por período** (por forma de pagamento e profissional), **produção por profissional**, **taxa de faltas**. | Nova — **Em aberto** (Q-REL-03) |
| RN-REL-025 | Relatórios com dados de pacientes ficam na auditoria (quem gerou, filtros). | Nova (LGPD) |
| RN-REL-026 | Cada usuário pode **salvar filtros** com um nome e vê a lista dos relatórios que **ele mesmo** gerou recentemente (tirada da auditoria da RN-REL-025). Um clique gera de novo com os mesmos filtros, sempre respeitando a permissão atual (RN-REL-002). Filtros salvos e recentes são pessoais. | Nova (D-051) |

## 3. Critérios de aceite

- CA-REL-001: paciente com atendimento há 7 meses e outro há 1 mês **não** aparece em "retorno 6 meses".
- CA-REL-002: atendimento cancelado hoje não conta em "atendimentos do dia"; marcado como falta conta em "faltas do dia".
- CA-REL-003: os totais financeiros do painel batem com a soma das parcelas no módulo financeiro (teste de consistência da projeção).

## 4. Questões em aberto

- **Q-REL-01**: Aniversariantes: incluir pacientes sem plano?
- **Q-REL-02**: O dentista vê os números financeiros da clínica inteira ou só os dele?
- **Q-REL-03**: Quais relatórios novos são prioridade?

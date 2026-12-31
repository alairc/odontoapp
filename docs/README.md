# OdontoApp — Documentação

Documentação do novo OdontoApp, um SaaS para clínicas odontológicas, reescrito do zero a partir do sistema legado (`odontoapp/adminapp`, Laravel 7).

Toda a documentação fica em `docs/` e é escrita em pt-BR.

## Ordem de leitura

1. [PROGRESS.md](PROGRESS.md): fase atual, próximo passo e histórico.
2. [Diagnóstico do legado](diagnostico/): o que existe hoje, como está organizado e o que está quebrado.
   - [Inventário do legado](diagnostico/inventario-legado.md)
   - [Mapa de contextos e donos das tabelas](diagnostico/mapa-de-contextos.md)
   - [Problemas conhecidos (bugs, segurança, dados)](diagnostico/problemas-conhecidos.md)
3. [PRDs](prd/): regras de negócio numeradas (`RN-<AREA>-NNN`) e critérios de aceite (`CA-<AREA>-NNN`).
4. [ADRs](adr/): decisões de arquitetura e de tecnologia.

## PRDs

| PRD | Área | Sigla das RNs |
|---|---|---|
| [PRD-000](prd/PRD-000-visao-geral.md) | Visão geral, personas, glossário, módulos | `RN-GER` |
| [PRD-001](prd/PRD-001-identidade-e-acesso.md) | Contas (clínicas), usuários e permissões | `RN-IAM` |
| [PRD-002](prd/PRD-002-pacientes.md) | Cadastro de pacientes | `RN-PAC` |
| [PRD-003](prd/PRD-003-agenda.md) | Agenda, bloqueios, configuração de horários e feriados | `RN-AGE` |
| [PRD-004](prd/PRD-004-prontuario-clinico.md) | Prontuário: evoluções, anamnese, exames, receitas e atestados | `RN-PRO` |
| [PRD-005](prd/PRD-005-catalogos.md) | Catálogos: procedimentos, convênios, grupos, modelos | `RN-CAT` |
| [PRD-006](prd/PRD-006-planos-de-tratamento-e-financeiro.md) | Planos de tratamento, orçamentos, parcelas e pagamentos | `RN-PLA`, `RN-FIN` |
| [PRD-007](prd/PRD-007-relatorios-e-painel.md) | Painel inicial e relatórios | `RN-REL` |
| [PRD-008](prd/PRD-008-backoffice.md) | Backoffice de gestão de contas (senha + IP) | `RN-BKO` |
| [PRD-009](prd/PRD-009-assinaturas.md) | Planos de assinatura, cadastro pelo site e aprovação no backoffice | `RN-ASS` |
| [PRD-010](prd/PRD-010-notificacoes.md) | Avisos por e-mail da plataforma | `RN-NOT` |
| [PRD-011](prd/PRD-011-migracao-do-legado.md) | Migração dos dados do legado | `RN-MIG` |

## Design

- [Identidade visual](design/identidade-visual.md): direção A, "Clínico sóbrio" (D-026), com os tokens de cor, tipografia e forma.

## Qualidade

- [Plano de correções e testes](qualidade/plano-de-correcoes-e-testes.md): cada falha do legado → regra que corrige → teste Pest que comprova.

## Como ler o status de cada regra

Cada RN traz a **origem** e um **status**:

| Status | Significado |
|---|---|
| **Mantida** | Comportamento do legado que continua igual |
| **Corrigida** | O legado tinha a intenção, mas a implementação estava errada; a nova versão corrige |
| **Nova** | Não existe no legado; é proposta para o novo sistema |
| **Em aberto** | Depende de decisão de negócio; ver a seção "Questões em aberto" de cada PRD |

A origem aponta para o arquivo do legado (`adminapp/...`) onde a regra foi encontrada, para facilitar a conferência.

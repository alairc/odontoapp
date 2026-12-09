# PROGRESS

## Handoff

- **Fase atual:** 0 — Diagnóstico e regras de negócio.
- **Onde parou:** legado analisado; diagnóstico, mapa de contextos, PRD-000 a PRD-008 e plano de correções e testes escritos. Decisões D-001 a D-003 registradas (abaixo). ADRs só listados (propostos).
- **Próximo passo concreto:** o dono do produto responde às questões em aberto (lista consolidada abaixo, começando pelas de PRD-001 e PRD-008); depois, fechar os PRDs e iniciar a parte técnica (ADR-0001 a 0006, 0015 e 0016 detalhados).

## Decisões do dono do produto

| ID | Data | Decisão | Onde está refletida |
|---|---|---|---|
| D-001 | 2026-12-09 | Todas as falhas do legado são corrigidas na nova versão, cada uma com teste Pest | RN-GER-010, [plano de correções e testes](qualidade/plano-de-correcoes-e-testes.md) |
| D-002 | 2026-12-09 | Nenhum admin dentro da plataforma; contas geridas por backoffice separado, restrito por senha e IP | RN-IAM-006, RN-IAM-014, [PRD-008](prd/PRD-008-backoffice.md), ADR-0016 |
| D-003 | 2026-12-09 | Permissões começam pelas que já existem no legado, aplicadas no servidor, com modelo preparado para evoluir | PRD-001 §2.3 e §2.4, ADR-0015 |
| D-004 | 2026-12-09 | Permissões liberadas para todos por padrão; o catálogo existe e é verificado; titular e dentistas podem restringir as permissões dos outros usuários | RN-IAM-021 a RN-IAM-024 |
| D-005 | 2026-12-09 | Planos de assinatura criados e confirmados só pelo backoffice; no site o cliente escolhe o plano e se cadastra, e a conta só é ativada com aceite no backoffice | [PRD-009](prd/PRD-009-assinaturas.md), RN-IAM-003, RN-BKO-019 |
| D-006 | 2026-12-09 | Limites dos planos: número de dentistas, de usuários e armazenamento para exames | RN-ASS-004, RN-ASS-007 a RN-ASS-012 |
| D-007 | 2026-12-09 | Cobrança manual na v1 (fatura gerada pelo sistema, pagamento registrado no backoffice), com gateway atrás de porta para depois | RN-ASS-050 a RN-ASS-056, ADR-0013 |
| D-008 | 2026-12-09 | 10 dias de carência; depois, quem acessa cai na tela de inadimplência com as faturas em aberto | RN-ASS-060 a RN-ASS-066, RN-IAM-005 |
| D-009 | 2026-12-09 | 60 dias grátis após a aprovação | RN-ASS-040 a RN-ASS-044 |

## Fases

### Fase 0 — Diagnóstico e regras de negócio
- [x] Inventário de stack e versões do legado
- [x] Mapa de contextos e dono de cada tabela
- [x] Problemas conhecidos (segurança, perda de dados, bugs)
- [x] PRDs com RNs numeradas (PRD-000 a PRD-008)
- [x] Plano de correções e testes (falha → RN → teste Pest)
- [ ] Respostas às questões em aberto e revisão dos PRDs
- [x] PRD de `Subscriptions` (PRD-009)
- [ ] PRD de `Notifications`

### Fase 1 — Fundação técnica
- [ ] ADR-0001 a ADR-0006 detalhados e aceitos
- [ ] Docker + Makefile + CI (`make ci`)
- [ ] Shared kernel (`Money`, `Uuid`, `Clock` com fuso da clínica, `Cpf`, `Cnpj`, `Cep`, `Phone`, `Email`, `DomainException`, outbox/inbox, `ProblemDetails`, `TenantContext`)
- [ ] `config/modules.php` + testes de arquitetura (incluindo S-01, S-03, S-04, S-05, D-04 do plano de correções)
- [ ] Teste de isolamento entre contas gerado por rota (S-02)
- [ ] `Authorizer` e catálogo de permissões da v1 (ADR-0015)
- [ ] Backoffice: guard próprio, allowlist de IP, operadores por comando (ADR-0016)

### Fase 2 em diante — Um módulo por vez
Ordem sugerida no [mapa de contextos](diagnostico/mapa-de-contextos.md#5-ordem-sugerida-de-construção): IdentityAccess + Clinics → Patients → Scheduling → ClinicalRecords → Catalog → TreatmentPlans → Receivables → Reporting → Notifications → Subscriptions.

### Fase final — Migração de dados e desligamento do legado
- [ ] ETL do legado (ADR-0009) com conferência por clínica
- [ ] Período de operação paralela e corte

## Questões em aberto (consolidado)

| ID | Pergunta resumida | PRD |
|---|---|---|
| Q-ASS-04 | Confirmar prazos: pedido pendente expira em 30 dias; dados de pedido recusado apagados em 90 dias | 009 |
| Q-ASS-06 | Dados para nota fiscal da mensalidade no cadastro? | 009 |
| Q-ASS-07 | Na tela de inadimplência, faturas visíveis a todos ou só ao titular (+ `reports.financial`)? | 009 |
| Q-ASS-08 | Vencimento da fatura: 5 dias após a emissão? | 009 |
| Q-ASS-09 | Depois de quantos dias de inadimplência a conta pode ser encerrada? Destino dos dados | 009 |
| Q-ASS-10 | Troca de plano no meio do ciclo: proporcional ou só na próxima fatura? | 009 |
| Q-ASS-11 | Durante o teste, a clínica troca de plano livremente? | 009 |
| Q-BKO-02 | Exigir 2FA (TOTP) dos operadores, além de senha e IP? (recomendado) | 008 |
| Q-BKO-03 | Destino dos dados de conta encerrada | 008 |
| Q-BKO-04 | Suporte pode "ver como o cliente" (com autorização do titular)? | 008 |
| Q-IAM-02 | Um dentista pode usar o mesmo login em várias clínicas? | 001 |
| Q-IAM-04 | 2FA opcional para usuários das clínicas? | 001 |
| Q-IAM-05 | Existem clínicas com filiais que compartilham pacientes? | 001 |
| Q-IAM-06 | Recepção sem `plans.change_responsible` pode criar plano escolhendo o responsável? | 001 |
| Q-IAM-07 | Qualquer dentista pode restringir permissões de outro dentista, ou só o titular? | 001 |
| Q-PAC-01 | Convênio do paciente deve vir das tabelas de preço? | 002 |
| Q-PAC-02 | Exigir responsável legal para menores? | 002 |
| Q-PAC-03 | Opções de gênero e estado civil | 002 |
| Q-PAC-04 | Prazo de guarda do prontuário (jurídico) | 002 |
| Q-PAC-05 | Foto do paciente? | 002 |
| Q-AGE-01 | Criar o status "Atendido"? | 003 |
| Q-AGE-02 | Como "Lembrete" é usado hoje? | 003 |
| Q-AGE-03 | Permitir agendar no passado? | 003 |
| Q-AGE-04 | Impedir o mesmo paciente em duas agendas no mesmo horário? | 003 |
| Q-AGE-05 | Sábado e horários diferentes por dia? | 003 |
| Q-AGE-06 | Agendamento recorrente de paciente? | 003 |
| Q-AGE-07 | Lembretes automáticos na v1? | 003 |
| Q-PRO-01 | Tamanho máximo da evolução | 004 |
| Q-PRO-02 | Janela de correção da evolução | 004 |
| Q-PRO-03 | Anamnese do paciente precisa de revisão? | 004 |
| Q-PRO-04 | Assinatura do paciente na anamnese? | 004 |
| Q-PRO-05 | Imprimir solicitação de exame? | 004 |
| Q-PRO-06 | Tamanho máximo de arquivo e cota | 004 |
| Q-PRO-07 | Assinatura digital ICP-Brasil / controle especial | 004 |
| Q-PRO-08 | Odontograma? | 004 |
| Q-CAT-01 | Vários convênios com preços próprios ou só particular x convênio? | 005 |
| Q-CAT-02 | O que é "Reembolso Caixa"? | 005 |
| Q-CAT-03 | Código TUSS? | 005 |
| Q-PLA-01 | Plano também funciona como orçamento recusável? | 006 |
| Q-PLA-02 | Controlar execução de cada item? | 006 |
| Q-PLA-03 | Imprimir orçamento/contrato? | 006 |
| Q-FIN-01 | Centavos da divisão na primeira ou na última parcela? | 006 |
| Q-FIN-02 | Pagamento parcial de parcela existe? | 006 |
| Q-FIN-03 | Devolução em plano cancelado com valor pago | 006 |
| Q-FIN-04 | Precisam de caixa/despesas ou só contas a receber? | 006 |
| Q-FIN-05 | Taxas e prazo de recebimento do cartão? | 006 |
| Q-REL-01 | Aniversariantes sem plano entram? | 007 |
| Q-REL-02 | Dentista vê financeiro da clínica toda? | 007 |
| Q-REL-03 | Relatórios novos prioritários | 007 |

## Histórico

- 2026-12-09 — Fase 0 iniciada: análise do legado `adminapp` (Laravel 7) e criação de `docs/` com diagnóstico, mapa de contextos e PRD-000 a PRD-007.
- 2026-12-09 — Decisões D-001 a D-003: PRD-001 reescrito (sem admin, titular da conta, permissões v1), PRD-008 (backoffice) e plano de correções e testes criados; ADR-0015 e 0016 propostos.
- 2026-12-09 — Decisões D-004 e D-005: permissões liberadas por padrão e restringíveis por titular/dentistas (PRD-001 reescrito); PRD-009 criado (planos de assinatura, cadastro pelo site, aprovação no backoffice); PRD-008, ADRs 0013/0015 e plano de testes ajustados.
- 2026-12-09 — Decisões D-006 a D-009 (limites, cobrança manual, carência de 10 dias com tela de inadimplência, 60 dias grátis): PRD-009 reescrito com teste grátis, faturas, inadimplência e máquina de situações; PRD-001, 004, 008, ADR-0013 e plano de testes ajustados.

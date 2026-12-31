# Plano de correções e testes

> **Decisão do dono do produto (2026-12-09):** todas as falhas listadas em [problemas conhecidos](../diagnostico/problemas-conhecidos.md) serão corrigidas na nova versão, cada uma com teste automatizado em **Pest**.

## 1. Como os testes comprovam as correções

Cada falha vira pelo menos um teste cujo nome cita a regra (`RN-…`) e o problema (`S-…`, `D-…`, `B-…`). O script de cobertura de RNs da CI falha se uma RN obrigatória ficar sem teste.

```php
it('RN-AGE-010 / B-03: recusa agendamento sobreposto no mesmo profissional', function () { … });
```

Nem toda correção pode ser provada só por teste **unitário**. Usamos as suítes do Pest da referência:

| Suíte | O que prova aqui | Depende de |
|---|---|---|
| **Unit** | Regras de domínio puras: cálculo do plano, divisão de parcelas, máquina de estados da agenda, conflito de horários, avaliação de permissões, validação de CPF, token de anamnese | Nada (sem framework, sem banco) |
| **Integration** | Repositórios filtrando por conta, RLS do PostgreSQL, travas contra concorrência, idempotência de consumidores de eventos | PostgreSQL real |
| **Feature** | Endpoints ponta a ponta: isolamento entre contas, 403/404, `problem+json`, backoffice por IP, sessão | PostgreSQL real |
| **Architecture** | Proibições estruturais: SQL bruto com interpolação, `public/` para arquivos, `env()` fora de config, debug esquecido, backoffice sem acesso a dados clínicos | Nada |
| **Concurrency** | Dois agendamentos simultâneos no mesmo horário | PostgreSQL real, duas conexões |

As regras de negócio (o grosso das correções) ficam em **Unit**, rápidas e sem banco. As falhas de segurança e isolamento precisam de **Feature/Integration**, porque o defeito estava justamente na integração com banco e HTTP.

## 2. Mapa falha → regra → teste

### 2.1 Segurança e privacidade

| Falha | Correção (RN) | Teste Pest | Suíte |
|---|---|---|---|
| S-01 login como usuário 1 ao reportar erro | Erros vão para Sentry; o handler não toca na sessão | `S-01: uma exceção não autentica nem altera o usuário da sessão` | Feature |
| | | `S-01: arch — nenhum código fora de IdentityAccess chama Auth::login*` | Architecture |
| S-02 vazamento entre clínicas | RN-IAM-001, RN-GER-002 | `RN-IAM-001: para cada rota com {id}, recurso de outra conta responde 404` (gerado da lista de rotas) | Feature |
| | | `RN-IAM-001: buscas e autocompletes nunca retornam registros de outra conta` (pacientes, procedimentos, exames, grupos, convênios) | Feature |
| | | `RN-IAM-001: a RLS bloqueia SELECT de outra conta mesmo sem filtro na consulta` | Integration |
| | | `RN-IAM-001: repositório sem TenantContext lança exceção` | Unit |
| S-03 SQL injection | Query Builder com bindings | `S-03: arch — proibido DB::raw/whereRaw/select com interpolação de variável` | Architecture |
| | | `S-03: filtros de relatório com payload malicioso não alteram o resultado` (dataset de payloads) | Feature |
| S-04 arquivos de exame públicos | RN-PRO-030 | `RN-PRO-030: download sem assinatura válida responde 403` | Feature |
| | | `RN-PRO-030: URL assinada expira em 5 minutos` (com `FrozenClock`) | Unit |
| | | `RN-PRO-030: usuário de outra conta não obtém URL do arquivo` | Feature |
| | | `S-04: arch — nada grava em public_path()` | Architecture |
| S-05 segredos no código | Segredos em variáveis de ambiente; token opaco (RN-PRO-016) | `S-05: arch — proibido env() fora de config/ e literais de chave/segredo` | Architecture |
| | | `RN-PRO-016: token de anamnese é aleatório, de uso único e expira em 72 h` | Unit |
| S-06 exclusão por GET | API REST com `DELETE` | `S-06: nenhuma rota GET altera estado` (varredura das rotas) | Feature |
| S-07 auto-registro aberto | RN-IAM-010, RN-IAM-005, RN-ASS-024 | `RN-IAM-010: não existe registro público de usuário avulso` · `convite expirado ou usado é recusado` | Feature / Unit |
| | | `RN-ASS-024: cadastro do site não cria usuário até a aprovação no backoffice, e o login responde INVALID_CREDENTIALS` | Feature |
| | | `RN-ASS-022: cadastro com CPF/CNPJ de conta existente é recusado com mensagem genérica` | Feature |

### 2.4 Regras novas de assinatura que exigem teste desde a fundação

Não corrigem falhas do legado, mas bloqueiam o acesso de clientes, então entram com teste desde o primeiro dia (todas com `FrozenClock`):

| Regra | Teste Pest | Suíte |
|---|---|---|
| RN-ASS-040 | `RN-ASS-040: teste de 60 dias a partir da aprovação` · `RN-ASS-041: segundo teste para o mesmo CNPJ é negado` | Unit |
| RN-ASS-050/056 | `RN-ASS-050: primeira fatura no dia seguinte ao fim do teste` · `RN-ASS-056: geração idempotente por ciclo` | Unit + Integration |
| RN-ASS-060/061 | `RN-ASS-060: no 10º dia de atraso o acesso continua e há aviso` · `RN-ASS-061: no 11º dia a conta fica inadimplente` (dataset de datas, inclusive virada de mês e fuso) | Unit |
| RN-ASS-062/063 | `RN-ASS-062: conta inadimplente responde 402 em todo endpoint de negócio` (gerado da lista de rotas) · `RN-ASS-063: só titular e reports.financial veem as faturas` | Feature |
| RN-ASS-064 | `RN-ASS-064: link de anamnese funciona com a conta inadimplente` | Feature |
| RN-ASS-065 | `RN-ASS-065: pagamento registrado libera o acesso na requisição seguinte` | Feature |
| RN-ASS-050/054 (D-094) | `RN-ASS-050: conta bloqueada não gera fatura` · `RN-ASS-050: ciclo do dia 31 volta ao dia 31` · `RN-ASS-054: estorno depois da carência bloqueia a conta` | Unit + Feature |
| RN-ASS-007/008/009 | `RN-ASS-007..009: limites de dentistas, usuários e armazenamento` (dataset) | Unit |
| S-08 permissões não aplicadas | RN-IAM-020 a RN-IAM-026 | `RN-IAM-020: <ação> sem <permissão> responde 403` (dataset com todas as permissões do catálogo: o usuário de teste tem tudo menos a permissão da linha) | Feature |
| | | `RN-IAM-021: usuário novo recebe todas as permissões; permissão nova é concedida a todos` | Unit |
| | | `RN-IAM-022: colaborador não altera permissões; titular e profissional alteram` | Unit |
| | | `RN-IAM-023: ninguém altera as próprias permissões nem as do titular` | Unit |
| | | `RN-IAM-025: responsável edita e exclui o próprio plano sem plans.edit_any` | Unit |
| | | `RN-IAM-014: titular tem toda permissão, inclusive uma criada depois` | Unit |
| S-09 permissões em sessão | RN-IAM-027 | `RN-IAM-027: permissão removida vale na requisição seguinte` | Feature |
| S-11 superusuário de plataforma na aplicação | RN-IAM-006, RN-IAM-013 | `RN-IAM-006: nenhum usuário acessa recurso de conta diferente da sua, qualquer que seja o tipo` · `RN-IAM-013: tipo de usuário aceita só Profissional ou Colaborador` | Feature / Unit |
| S-10 dados sensíveis em e-mail de erro | Sentry com remoção de dados sensíveis | `S-10: o contexto enviado ao Sentry não contém campos do prontuário nem do corpo da requisição` | Unit |
| Backoffice | RN-BKO-001 a 010 | `RN-BKO-002: IP fora da lista responde 404` · `RN-BKO-003: lista vazia bloqueia tudo` · `RN-BKO-004: X-Forwarded-For de proxy não confiável é ignorado` · `RN-BKO-001: sessão da aplicação não vale no backoffice` · `RN-BKO-006: bloqueio após 5 tentativas` · `RN-BKO-008: não existe rota para criar operador nem redefinir 2FA` · `RN-BKO-009: sem código TOTP válido não há acesso` · `RN-BKO-013: código TOTP reutilizado é recusado` · `RN-BKO-012: código de recuperação é de uso único` · `RN-BKO-016: ação sensível pede novo código após 15 min` | Feature |
| | | `RN-BKO-027: backoffice só usa Contracts de consultas agregadas` · `RN-BKO-028: backoffice não cria sessão de usuário da clínica nem lê dados de pacientes ou do prontuário` | Architecture |
| | RN-BKO-024, 031 a 038, RN-ASS-067 | `RN-BKO-024: encerrar exige motivo, nome digitado e novo código 2FA` · `RN-BKO-031: encerramento gera exportação completa com os arquivos originais dos exames` · `RN-BKO-032: link de download expira em 90 dias e exige código enviado por e-mail` · `RN-BKO-033: dados de conta encerrada não aparecem em nenhuma rota da aplicação nem do backoffice` · `RN-BKO-033: arquivo que não confere impede apagar do banco` · `RN-BKO-034: eliminação roda ao fim do prazo de cada paciente e não antes` · `RN-BKO-035: não existe rota para extrair dados de conta encerrada` · `RN-BKO-036: sem pedido do titular, encerra só 30 dias depois do aviso` · `RN-BKO-037: desfaz até o 7º dia` · `RN-BKO-038: documento e e-mails liberados depois dos 7 dias` · `RN-ASS-067: conta encerrada não gera fatura` | Feature |

### 2.2 Perda ou corrupção de dados

| Falha | Correção (RN) | Teste Pest | Suíte |
|---|---|---|---|
| D-01 parcelas recriadas ao editar plano | RN-PLA-030, RN-FIN-001 | `RN-PLA-030: aditivo ajusta só parcelas não pagas; pagas ficam idênticas` | Unit |
| | | `D-01: editar plano aprovado preserva IDs, datas e formas de pagamento das parcelas pagas` | Feature |
| D-02 anamnese sobrescrita | RN-PRO-012 | `RN-PRO-012: cada preenchimento gera nova versão; versões antigas são imutáveis` | Unit + Integration |
| D-03 evoluções editáveis/apagáveis | RN-PRO-004, RN-PRO-005 | `RN-PRO-004: só o autor corrige, só em 24 h (Clock), e gera versão` · `RN-PRO-007: após 24 h a evolução é imutável e aceita adendo` · `RN-PRO-005: anular exige motivo; não há exclusão` | Unit |
| D-04 dinheiro em float | RN-GER-004, `Money` | `RN-FIN-001: soma das parcelas é exatamente o valor do plano` (dataset: 100/3, 0,01/2, 999,99/12…) | Unit |
| | | `D-04: arch — proibido float em Domain e colunas float/decimal em migrations de dinheiro` | Architecture |
| D-05 fim de horário ambíguo | RN-AGE-004 | `RN-AGE-004: 09:00–10:00 ocupa 09:00 e 09:30 e libera 10:00` | Unit |
| | | `D-05: migração converte horário final dos registros com id ≤ 702` | Integration (ETL) |
| D-06 enums como inteiros/strings soltos | Enums com `CHECK` | `D-06: status inválido no banco é rejeitado pela constraint` | Integration |
| D-07 idade digitada | RN-PAC-006 | `RN-PAC-006: idade calculada pela data de nascimento e pelo Clock` | Unit |
| Guarda do prontuário (D-019) | RN-PAC-033, RN-PAC-034 | `RN-PAC-034: anonimiza só com 20 anos completos do último registro clínico (Clock)` · `RN-PAC-034: novo registro clínico adia a data de anonimização` · `RN-PAC-033: pedido de anonimização antes do prazo bloqueia o cadastro e fica registrado` | Unit / Integration |
| D-08 parcelas soltas ao excluir plano | RN-PLA-040 | `RN-PLA-040: cancelar plano cancela parcelas em aberto e mantém as pagas` | Unit + Integration (consumidor do evento) |

### 2.3 Bugs funcionais

| Falha | Correção (RN) | Teste Pest | Suíte |
|---|---|---|---|
| B-01 anamnese online não salva | RN-PRO-016, RN-PRO-017 | `RN-PRO-017: envio pelo link salva nova versão sem usuário logado e expira o link` | Feature |
| B-02 bloqueio só visual | RN-AGE-020 | `RN-AGE-020: agendar em slot bloqueado (grade ou pontual) é recusado` | Unit |
| B-03 sem conflito no servidor | RN-AGE-010 | `RN-AGE-010: sobreposição recusada; cancelado/faltou não conta` (dataset de intervalos) | Unit |
| | | `RN-AGE-010: duas requisições simultâneas, só uma vence` | Concurrency |
| B-04 remarcar sem verificação | RN-AGE-013 | `RN-AGE-013: remarcar aplica conflito, bloqueio e expediente; cancelado não remarca` | Unit |
| Grade fixa no código (D-021) | RN-AGE-006, RN-AGE-007 | `RN-AGE-006: sábado e domingo aceitam agendamento só se estiverem na grade, no horário daquele dia` (dataset por dia da semana) · `RN-AGE-007: mudar a grade a partir de uma data não altera agendamentos já marcados e lista os que ficaram fora do expediente` | Unit |
| Status livre / sem Atendido (D-020) | RN-AGE-030, 033, 035 a 037 | `RN-AGE-030: transições fora da tabela falham com INVALID_STATUS_TRANSITION` (dataset De × Para) · `RN-AGE-033: Atendido antes do horário de início é recusado` · `RN-AGE-036: Atendido volta para Confirmado só no mesmo dia e com motivo (Clock)` · `RN-AGE-035: relatório de atendidos ignora Confirmado` · `RN-AGE-037: ETL converte Confirmado passado em Atendido e mantém o futuro` | Unit / Integration |
| B-05 data de pagamento e nota fiscal ignoradas | RN-FIN-010, RN-FIN-011, RN-FIN-012 | `RN-FIN-010: data informada é gravada` · `RN-FIN-011: crédito sugere a data de vencimento` · `RN-FIN-012: nota fiscal é persistida` | Unit + Feature |
| B-06 retorno lista quem já voltou | RN-REL-022 | `RN-REL-022: paciente com atendimento recente ou agendamento futuro não entra no retorno` | Integration |
| B-07 painel com valores fixos | RN-REL-001 | `RN-REL-001: faltas do dia e retornos calculados para a conta atual` | Integration |
| B-08 "minha conta" busca usuário errado | — | `B-08: GET /me devolve o próprio usuário` | Feature |
| B-09 busca da agenda | RN-AGE-045 | `RN-AGE-045: busca por paciente restrita ao profissional e à conta` | Integration |
| B-10 desconto divergente | RN-PLA-012 | `RN-PLA-012: total = Σ(valor × qtd) − desconto; desconto > subtotal é recusado` (dataset) | Unit |
| Dente e face no item (D-023) | RN-PLA-013 | `RN-PLA-013: dente FDI e face válidos aceitos, inválidos recusados com TOOTH_INVALID` (dataset 11–48, 51–85) | Unit |
| B-11 feriados globais e só até 2025 | RN-AGE-040 | `RN-AGE-040: feriado municipal só aparece para contas daquela cidade` | Unit |
| B-12 relações erradas nos models | Modelos novos, sem herança do legado | Coberto pelos testes de repositório de cada módulo | Integration |
| B-13 convênios da clínica 1 fixos | RN-CAT-010 | Coberto por `RN-IAM-001: buscas e autocompletes…` | Feature |

## 3. Regras para quem implementa

1. Toda falha da tabela tem o teste escrito **antes** da correção (o teste descreve a regra e falha sem ela).
2. As RNs listadas aqui entram em `scripts/rn-required.txt` da fase em que o módulo é construído.
3. O teste de isolamento entre contas (S-02) e os testes de arquitetura (S-01, S-03, S-04, S-05, D-04) entram na **Fase 1**, antes de qualquer módulo de negócio, e valem para todos os módulos que vierem depois.
4. Nada é considerado pronto sem `make ci` verde, com todas as suítes.

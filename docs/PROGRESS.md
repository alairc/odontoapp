# PROGRESS

## Handoff

- **Fase atual:** 1 — Fundação técnica, na branch `feat/fase-1-fundacao`. Roteiro em `prompt-fase-1-fundacao.md` (8 etapas, uma por vez, cada uma com commit).
- **Onde parou:** etapa 1 concluída — `CLAUDE.md` na raiz com ritual de sessão, regras invioláveis (referência §10 adaptada aos ADRs) e regras de trabalho.
- **Próximo passo concreto:** etapa 2 — confirmar as versões (PHP, Laravel, PostgreSQL, Redis, Node), criar `backend/` (Laravel), `frontend/`, `docker/`, `scripts/`, Dockerfile multi-stage, `compose.yaml`, `compose.ci.yaml`, Makefile do ADR-0005 e o init do PostgreSQL (extensões, papéis `odonto_migrator`/`odonto_app`/`odonto_backoffice`/`odonto_system`, banco `odonto_test`). Critério: `make up` com todos os serviços saudáveis e `make test` rodando.
- **Design (em paralelo à fase 1):** identidade visual decidida (D-026), em `docs/design/identidade-visual.md`. Primeira rodada de protótipos completa no canvas, aguardando revisão do dono do produto: login e layout, agenda, ficha do paciente com anamnese pelo link, plano de tratamento com parcelas e pagamento, painel, inadimplência, assinatura, site de planos e cadastro. As questões Q-* tocadas aparecem marcadas nas próprias telas. Segunda rodada também completa no canvas, em seis páginas novas: pacientes (lista com busca e paginação, cadastro e edição, exclusão bloqueada), usuários e permissões (lista com titular, convite com `PLAN_LIMIT_REACHED`, permissões por área, cor e CRO/UF, aceite público do convite), catálogos (procedimentos por tabela de preço com reajuste, grupos, modelos de evolução, exames e receita), receita e atestado (editor, rascunho → emitido → anulado, prévias A5), relatórios (índice, inadimplentes completo, três resumidos) e lista de planos e contas a receber. Telas com Q-* marcadas: Q-PAC-01/02/03/05, Q-IAM-04/07, Q-CAT-01/02/03, Q-PRO-07, Q-REL-01/02/03. Terceira rodada, na página "Configurações e conta": dados da clínica, feriados da clínica, minha conta com troca de senha e cadastro rápido de paciente no agendamento (Q-IAM-04 marcada). O submenu de Configurações ganhou "Feriados" e "Dados da clínica". Quarta rodada, na página "Prontuário e plano: ações": anamnese preenchida na clínica com versões, exames (nova solicitação, resultados, limite de armazenamento) e ações do plano aprovado (aditivo, cancelamento com motivo, estorno). Q-* marcadas: Q-PRO-03/04/05/06, Q-FIN-01/03. O que foi criado sem estar nos PRDs está listado no histórico de 2026-12-10, para validação. Quinta rodada, na página "Prontuário: casos secundários": versões da evolução (correção pela autora em 24 h, adendo, anulação), link de anamnese inválido na visão do paciente e exportação de dados com pedido de anonimização (LGPD). Q-* marcada: Q-PRO-01. As lacunas da quinta rodada viraram as decisões D-027 a D-029 e já estão nas telas. As duas lacunas da terceira rodada (dados da clínica, troca de e-mail) viraram a D-030. As questões do prontuário (Q-PRO-01, 03 a 07) viraram a D-031, e as marcas saíram das telas. As de pacientes e convênios (Q-PAC-01/02/03/05, Q-CAT-01) viraram a D-032, e as de usuários (Q-IAM-02/04/05/06/07) a D-033: o cadastro do paciente ganhou responsável legal para menor e convênio pelas tabelas, e o 2FA opcional entrou em Minha conta, no login e na tela de permissões. As de agenda (Q-AGE-02/03/04/06/07) e catálogos (Q-CAT-02/03) viraram a D-034: a agenda ganhou repetição de atendimento, avisos com confirmação e a marca de lembrete; procedimentos ganharam a coluna TUSS. As de planos e financeiro (Q-PLA-01/02/03, Q-FIN-01 a 05) viraram a D-035: o plano ganhou recusa pelo paciente, execução por item e pagamento parcial, e o cancelamento pede devolução ou retenção. Ainda há Q-* abertas de relatórios e assinaturas, a levar antes de cada módulo (D-024). Sexta rodada (D-036, 2026-12-11): todo o canvas passou para o estilo moderno da página inicial aprovada. O site usa a home nova no quadro "Site: página inicial e planos" (o quadro de proposta saiu); a aplicação tem barra lateral no gradiente, cartões com sombra suave, títulos maiores, chips arredondados e login, recuperação de senha e convite em tela cheia no gradiente. Textos, regras, estados e props não mudaram. As Direções visuais e as prévias A5 ficaram como estavam (concordado com o dono do produto). O nome fictício "Marina" virou "Maria" em todos os quadros, a pedido do dono do produto. No celular (até 800 px), as 26 telas com menu escondem a barra lateral: um botão de menu na barra do topo abre a gaveta, e escolher uma opção, tocar fora ou no X fecha de novo. O quadro "Painel no celular (menu retrátil)", na página do painel, mostra isso em 390 × 844. A tela de relatórios virou uma central: menu de relatórios à esquerda (Pacientes e Financeiro), parâmetros e "Gerar relatório" à direita, resultado com filtros usados e Imprimir, PDF e CSV, e janela de impressão com prévia da folha; novo quadro "Relatório impresso (A4)". Próximo passo: o dono do produto revisa o canvas e decide as propostas P-01 a P-13 de `docs/design/propostas-produto.md` (recomendação: P-01, P-03, P-06 e P-07 na v1); depois, levar os tokens da D-026 e da D-036 para `frontend/packages/ui` quando o `frontend/` existir. Sessões de design rodam no worktree `../odontoapp-design` (branch `design/identidade-visual`), nunca na pasta principal.
- **Questões em aberto:** o dono do produto decidiu deixar as restantes (lista abaixo) para decidir durante o desenvolvimento (D-024). **Regra:** antes de começar um módulo, levar ao dono do produto as questões do PRD daquele módulo, com proposta; a regra marcada "Em aberto" não é implementada até a decisão.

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
| D-010 | 2026-12-09 | Encerramento de conta inadimplente só manual, pelo backoffice | RN-ASS-066 |
| D-011 | 2026-12-09 | Cadastro exige dados fiscais da clínica (razão social, CNPJ, inscrição municipal) para a nota da mensalidade | RN-ASS-026 a RN-ASS-028, RN-ASS-057, RN-IAM-002 |
| D-012 | 2026-12-09 | Cadastro também exige nome fantasia, telefone e endereço comercial (separado do fiscal) | RN-ASS-026, RN-ASS-029, RN-IAM-002, RN-PRO-044 |
| D-013 | 2026-12-09 | Cadastro flexível: pessoa jurídica (CNPJ) ou pessoa física (CPF, ex.: dentista autônomo) | RN-ASS-025a, RN-ASS-026, RN-ASS-028, RN-IAM-002 |
| D-014 | 2026-12-09 | NFS-e da mensalidade emitida fora do sistema na v1; backoffice registra número e anexa o arquivo | RN-ASS-057 |
| D-015 | 2026-12-09 | Aceitas as propostas: faturas na tela de inadimplência só para titular e `reports.financial`; vencimento em 5 dias; troca de plano sem proporcional, na próxima fatura | RN-ASS-051, RN-ASS-063, RN-ASS-071 |
| D-016 | 2026-12-09 | 2FA (TOTP) obrigatório para todos os operadores do backoffice, além de senha e IP | RN-BKO-009, RN-BKO-011 a RN-BKO-016, ADR-0016 |
| D-017 | 2026-12-09 | Conta encerrada: exportação completa entregue ao titular (link por 90 dias), guarda cifrada e inacessível pelo prazo legal, anonimização ao fim | RN-BKO-024, RN-BKO-031 a RN-BKO-035 |
| D-018 | 2026-12-09 | Sem impersonação no backoffice na v1; no futuro, só leitura autorizada pelo titular, com prazo, revogável e auditada | RN-BKO-028, ADR-0016 |
| D-019 | 2026-12-09 | Prazo de guarda do prontuário: 20 anos do último registro clínico, como parâmetro do sistema (confirmar com assessoria jurídica) | RN-PAC-033, RN-PAC-034, RN-BKO-033 |
| D-020 | 2026-12-09 | Status Atendido criado, com transições fixas; reversão para Confirmado só no mesmo dia; relatórios contam só Atendido; Confirmado passado do legado vira Atendido na migração | RN-AGE-030, RN-AGE-035 a RN-AGE-037, RN-REL-023 |
| D-021 | 2026-12-09 | Agenda atende qualquer dia, sábado e domingo inclusive, com horário próprio por dia, configurado por agenda; mudança de grade não mexe em agendamentos já marcados | RN-AGE-002, RN-AGE-006, RN-AGE-007 |
| D-022 | 2026-12-09 | Evolução corrigida só pelo autor, até 24 h após o registro, com histórico de versões; depois, só adendo | RN-PRO-004, RN-PRO-007 |
| D-023 | 2026-12-09 | Odontograma fora da v1; dente (FDI) e face registrados de forma estruturada nos itens do plano de tratamento | RN-PLA-013, RN-PRO-048 |
| D-024 | 2026-12-09 | Questões restantes ficam em aberto e são decididas durante o desenvolvimento, antes de cada módulo | Handoff deste arquivo |
| D-025 | 2026-12-09 | Front-end com React + Vite (SPA e site estático), sem Next.js | ADR-0006 |
| D-026 | 2026-12-09 | Identidade visual: direção A, "Clínico sóbrio" (azul-petróleo, IBM Plex Sans, cantos de 6 px, telas densas), escolhida entre três direções | [Identidade visual](design/identidade-visual.md) |
| D-027 | 2026-12-10 | Adendo à evolução pode ser registrado a qualquer momento, também nas primeiras 24 h e por quem não é o autor | RN-PRO-007 |
| D-028 | 2026-12-10 | Exportação LGPD do paciente: inclui agendamentos; gera quem tem `patients.manage` e `clinical.view`; `.zip` com PDF, CSV/JSON e exames originais; download na hora, auditado | RN-PAC-032 |
| D-029 | 2026-12-10 | Pedido de anonimização: registra quem pode exportar; o bloqueio impede agendar, criar plano e emitir documentos; só o titular desfaz, com motivo | RN-PAC-033 |
| D-030 | 2026-12-10 | Só o titular edita os dados da clínica; o usuário não troca o próprio e-mail na v1 | RN-IAM-007, RN-IAM-031 (renumerada: o 030 já era de permissões) |
| D-031 | 2026-12-10 | Questões do prontuário: evolução até 5.000 caracteres; anamnese do paciente vale na hora, marcada "não revisada"; aceite simples sem assinatura desenhada; solicitação de exame impressa como a receita; 50 MB por arquivo, cota pelo plano; ICP-Brasil e controle especial depois da v1 | RN-PRO-002, 014, 015, 022, 031, 047 |
| D-032 | 2026-12-10 | Pacientes e convênios: tabelas de preço múltiplas, uma por convênio, e o convênio do paciente escolhido entre elas; responsável legal de menor opcional, com aviso na ficha; gênero e estado civil com a lista do PRD, opcionais; sem foto do paciente na v1 | RN-PAC-007, 008, 011; RN-CAT-003; RN-PLA-003 |
| D-033 | 2026-12-10 | Usuários: um login por clínica e sem filiais na v1; 2FA opcional por usuário, com códigos de recuperação e redefinição pelo titular; só o titular altera permissões e tipo de Profissionais; Colaborador sem `plans.change_responsible` segue sem criar plano | RN-IAM-019, 022, 024, 026, 032 a 034 |
| D-034 | 2026-12-10 | Agenda e catálogos: lembrete vira marca manual, sem envio automático na v1; agendar no passado e paciente em duas agendas avisam e pedem confirmação; atendimento recorrente simples, até 12 vezes; TUSS opcional no procedimento; "Reembolso Caixa" migra inativo | RN-AGE-014, 016, 017, 031; RN-CAT-002, 012 |
| D-035 | 2026-12-10 | Planos e financeiro: orçamento recusável pelo paciente; execução por item marcada no plano; orçamento em PDF com linha de assinatura; centavos na primeira parcela; pagamento parcial com saldo na parcela; cancelamento com devolução e/ou retenção com motivo; só contas a receber na v1, valores brutos | RN-PLA-014, 022, 024, 041; RN-FIN-001, 013, 030; RN-REL-023 |
| D-036 | 2026-12-11 | Estilo moderno da página inicial do site aprovado e estendido a todos os protótipos: gradiente escuro, destaque verde-água só sobre fundo escuro, cantos maiores, sombras em elementos que flutuam, títulos maiores. A D-026 continua valendo (cor #0B6E7F, IBM Plex Sans) | [Identidade visual](design/identidade-visual.md#d-036--estilo-moderno) |

## Fases

### Fase 0 — Diagnóstico e regras de negócio
- [x] Inventário de stack e versões do legado
- [x] Mapa de contextos e dono de cada tabela
- [x] Problemas conhecidos (segurança, perda de dados, bugs)
- [x] PRDs com RNs numeradas (PRD-000 a PRD-008)
- [x] Plano de correções e testes (falha → RN → teste Pest)
- [x] Respostas às questões críticas e revisão dos PRDs (as restantes ficam para o desenvolvimento, D-024)
- [x] PRD de `Subscriptions` (PRD-009)
- [ ] PRD de `Notifications`

### Fase 1 — Fundação técnica
- [x] ADR-0001 a ADR-0006, 0015 e 0016 detalhados e aceitos
- [x] Etapa 1: `CLAUDE.md` (ritual de sessão e regras invioláveis)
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

Decididas durante o desenvolvimento, antes do módulo correspondente (D-024).

| ID | Pergunta resumida | PRD |
|---|---|---|
| Q-ASS-04 | Confirmar prazos: pedido pendente expira em 30 dias; dados de pedido recusado apagados em 90 dias | 009 |
| Q-ASS-11 | Durante o teste, a clínica troca de plano livremente? | 009 |
| Q-REL-01 | Aniversariantes sem plano entram? | 007 |
| Q-REL-02 | Dentista vê financeiro da clínica toda? | 007 |
| Q-REL-03 | Relatórios novos prioritários | 007 |

## Histórico

- 2026-12-09 — Fase 0 iniciada: análise do legado `adminapp` (Laravel 7) e criação de `docs/` com diagnóstico, mapa de contextos e PRD-000 a PRD-007.
- 2026-12-09 — Decisões D-001 a D-003: PRD-001 reescrito (sem admin, titular da conta, permissões v1), PRD-008 (backoffice) e plano de correções e testes criados; ADR-0015 e 0016 propostos.
- 2026-12-09 — Decisões D-004 e D-005: permissões liberadas por padrão e restringíveis por titular/dentistas (PRD-001 reescrito); PRD-009 criado (planos de assinatura, cadastro pelo site, aprovação no backoffice); PRD-008, ADRs 0013/0015 e plano de testes ajustados.
- 2026-12-09 — Decisões D-006 a D-009 (limites, cobrança manual, carência de 10 dias com tela de inadimplência, 60 dias grátis): PRD-009 reescrito com teste grátis, faturas, inadimplência e máquina de situações; PRD-001, 004, 008, ADR-0013 e plano de testes ajustados.
- 2026-12-09 — Decisões D-010 (encerramento só manual), D-011 (dados fiscais no cadastro) e D-012 (nome fantasia, telefone e endereço comercial): PRD-009, PRD-001 e PRD-004 ajustados.
- 2026-12-09 — Decisões D-013 (cadastro PF ou PJ) e D-014 (NFS-e fora do sistema na v1): PRD-009 e PRD-001 ajustados.
- 2026-12-09 — Decisão D-015: propostas de Q-ASS-07, 08 e 10 aceitas; PRD-009 ajustado.
- 2026-12-09 — Decisão D-016: 2FA obrigatório no backoffice; PRD-008, ADR-0016 e plano de testes ajustados.
- 2026-12-09 — Decisão D-017: destino dos dados de conta encerrada (exportação ao titular, guarda pelo prazo legal, anonimização); PRD-008 e PRD-009 ajustados.
- 2026-12-09 — Decisão D-018: sem impersonação no backoffice na v1; PRD-008 e plano de testes ajustados.
- 2026-12-09 — Decisão D-019: prazo de guarda do prontuário (20 anos do último registro clínico); PRD-002, PRD-008 e plano de testes ajustados.
- 2026-12-09 — Decisão D-020: status Atendido na agenda; PRD-003, PRD-007 e plano de testes ajustados.
- 2026-12-09 — Decisão D-021: sábado e horário por dia na grade da agenda; PRD-003 e plano de testes ajustados.
- 2026-12-09 — Decisão D-022: janela de correção da evolução (24 h, depois adendo); PRD-004 e plano de testes ajustados.
- 2026-12-09 — Decisão D-023: odontograma fora da v1, dente e face estruturados no item do plano; PRD-004, PRD-006 e plano de testes ajustados.
- 2026-12-09 — Decisão D-024: fase 0 encerrada; questões restantes adiadas para o desenvolvimento, módulo a módulo. Próximo: ADRs da fundação técnica.
- 2026-12-09 — Decisão D-025 (Vite) e ADR-0001 a 0006, 0015 e 0016 escritos e aceitos; mapa de contextos ganhou o módulo `Backoffice`.
- 2026-12-09 — Fase 1, etapa 1: branch `feat/fase-1-fundacao` e `CLAUDE.md` com ritual de sessão e regras invioláveis.
- 2026-12-09 — Decisão D-026: identidade visual na direção A ("Clínico sóbrio"), escolhida entre três direções desenhadas em canvas; tokens em `docs/design/identidade-visual.md`.
- 2026-12-09 — Design: protótipos de login, recuperação de senha, layout geral e estados de erro (403, 404, conta não ativa, formulário, avisos, erro inesperado) na direção A.
- 2026-12-09 — Design: protótipos da agenda (PRD-003) na direção A: semana e dia, detalhe com transições de status (RN-AGE-030 a 036), novo registro nos três tipos, grade de horários com vigência (RN-AGE-006, 007, 021) e mensagens de conflito.
- 2026-12-09 — Design: protótipos da ficha do paciente, anamnese pelo link, plano de tratamento, painel, inadimplência, assinatura e site (planos e cadastro PF/PJ) na direção A.
- 2026-12-10 — Design: segunda rodada de protótipos na direção A (pacientes, usuários e permissões, catálogos, receita e atestado, relatórios, lista de planos). Criado sem estar nos PRDs, a validar: reenviar e cancelar convite pendente; "Emitir outro a partir deste" no documento anulado; prévia do PDF antes de baixar; total no rodapé das listas de planos e de inadimplentes; dias em atraso por parcela; contagem de procedimentos por grupo; filtro de dentista de referência na lista de pacientes; as 6 cores de agenda (o PRD só diz "6 opções do legado"); o campo "Finalidade" do atestado como texto livre.
- 2026-12-10 — Design: terceira rodada na direção A (dados da clínica, feriados, minha conta, cadastro rápido de paciente). Criado sem estar nos PRDs, a validar: só o titular edita os dados da clínica; os dados do contratante são editados na tela de assinatura; lista de fusos brasileiros; tamanho máximo do logotipo como `[TAMANHO MÁXIMO]`; feriado da clínica com intervalo "De/Até"; "bloquear a agenda" vale para todos os profissionais e pode ser ligado em feriados da plataforma; feriados da plataforma não são removidos; pontos facultativos fora da lista; pedir a senha atual para trocar a senha; botão de mostrar senha; e-mail só para leitura em "Minha conta"; cadastro rápido com nome, celular, nascimento e CPF; atalho "Agendar para" o paciente dono do CPF repetido.
- 2026-12-10 — Design: quarta rodada na direção A (anamnese na clínica e versões, exames, ações do plano). Criado sem estar nos PRDs, a validar: nova versão da anamnese começa com as respostas da anterior; prévia dos alertas no formulário; visão só leitura de versão antiga; observação opcional no aditivo; tabela "antes e depois" das parcelas no aditivo; parcela estornada vencida volta como "em atraso"; histórico do plano na tela; anular solicitação de exame mostrado só quando há resultado; barra de uso do armazenamento com `[N] GB`; mensagem de limite sugerindo remover arquivos antigos ou falar com o titular.
- 2026-12-10 — Design: quinta rodada na direção A (versões da evolução, link de anamnese inválido, exportação LGPD). Criado sem estar nos PRDs, a validar: motivo obrigatório na correção da evolução; tabela de versões com visão só leitura; adendo corrigível pelo autor nas primeiras 24 h; link revogado com a mesma mensagem de expirado e usado; página do link inválido sem nome da clínica nem do paciente e sem botão; caixa "Confirmo que a própria paciente pediu" na exportação e no pedido de anonimização; escopo da exportação por parte (evoluções com versões e anuladas, arquivos de exame, estornos); propostas de formato (PDF e CSV/JSON), de quem exporta (titular e `patients.manage` + `clinical.view`) e do que o bloqueio impede. Lacunas sem Q-*: adendo de quem não é autor dentro das 24 h; formato, permissão e entrega da exportação; agendamentos na exportação; efeito do bloqueio e se o pedido de anonimização pode ser desfeito. Pendência: versões para celular e tablet das telas internas, porque o uso em tablet segue em aberto na identidade visual.
- 2026-12-10 — Decisões D-027 a D-030 (adendo a qualquer momento; exportação LGPD do paciente; pedido de anonimização; dados da clínica só pelo titular e e-mail sem troca na v1). PRD-001 (RN-IAM-007, RN-IAM-030), PRD-002 (RN-PAC-032, 033) e PRD-004 (RN-PRO-007) ajustados; as notas de lacuna saíram das telas do canvas.
- 2026-12-10 — Decisão D-035 (planos e financeiro). PRD-006 (RN-PLA-014, 022, 024 nova, 041; RN-FIN-001, 013, 030 nova) e PRD-007 (RN-REL-023) ajustados. Detalhes acrescentados para validar: código `PAYMENT_EXCEEDS_BALANCE`, evento `PlanRefundRegistered` e a diferença entre "recusado" e "descartado". No canvas: plano de tratamento (etapa "recusado", tabela de execução dos itens, propriedade "parcial"), cancelamento com devolução e retenção, e relatório de atendidos com "procedimentos realizados".
- 2026-12-10 — Decisão D-034 (agenda e catálogos). PRD-003 (RN-AGE-014, 016, 017 nova, 031) e PRD-005 (RN-CAT-002, 012 nova) ajustados. Detalhes acrescentados para validar: códigos `APPOINTMENT_IN_PAST` e `PATIENT_DOUBLE_BOOKED`; repetição mensal pula datas inexistentes no mês; status Lembrete do legado migra como Agendado com a marca. No canvas: novo agendamento (propriedades "aviso" e "repetir"), detalhe do agendamento com "Marcar lembrete feito", quadro de regras da agenda com quatro cartões novos (a página Agenda teve quadros reposicionados) e coluna TUSS em procedimentos.
- 2026-12-10 — Decisões D-032 (pacientes e convênios) e D-033 (usuários e 2FA). PRD-001, 002, 005 e 006 ajustados. A regra do e-mail da D-030 virou RN-IAM-031, porque RN-IAM-030 já era de permissões (ADR-0015). Ampliações para validar: RN-IAM-024 (rebaixar Profissional só pelo titular, para fechar o contorno da RN-IAM-022) e RN-IAM-034 (2FA do titular redefinido só pelo backoffice). No canvas: cadastro do paciente (propriedade "menor"), lista, procedimentos, ficha, aceite do convite, Minha conta (propriedade "dfa"), permissões (redefinir 2FA) e login (estado "codigo-2fa").
- 2026-12-10 — Decisão D-031: questões do prontuário (Q-PRO-01, 03 a 07) respondidas; PRD-004 ajustado. No canvas: aceite na anamnese pelo link e na clínica, selo "não revisada" com "Marcar como revisada", "Imprimir (PDF)" na solicitação de exame, e as marcas Q-PRO saíram de evolução, exames, ficha e receita.
- 2026-12-11 — Decisão D-036 (estilo moderno). `docs/design/identidade-visual.md` ganhou tokens, cantos, sombras, regras de uso e tabela de contrastes AA. No canvas: SitePlanos recebeu a home aprovada (dois textos pequenos do hero trocados de #A9D3DA para #D5ECF0 por contraste) e o quadro SiteHomeNovo foi removido; SiteCadastro, as 26 telas com menu, login, recuperação de senha, convite, novo agendamento, estados, inadimplência e anamnese pelo link reestilizados. "Marina" virou "Maria" em todos os quadros. Ideias de produto para validar em `docs/design/propostas-produto.md` (P-01 a P-13).
- 2026-12-11 — Menu retrátil no celular, a pedido do dono do produto: nas 26 telas com barra lateral, abaixo de 800 px o menu vira gaveta (botão na barra do topo, fundo escurecido, fecha ao escolher opção, ao tocar fora ou no X; sem animação com `prefers-reduced-motion`). Novo quadro PainelCelular (Painel em 390 × 844) na página do painel.
- 2026-12-12 — Relatórios repensados a pedido do dono do produto: central com menu de relatórios, parâmetros por relatório, estado vazio antes de gerar, resultado com filtros usados (e resumo no de inadimplentes), Imprimir, PDF e CSV. Novo quadro RelatorioImpressao (A4, inadimplentes com parcelas). Para validar, por não estarem no PRD-007: o botão Imprimir (a RN-REL-010 fala em tela, PDF e CSV) e a escolha de orientação da folha (retrato ou paisagem). Q-REL-01, 02 e 03 seguem marcadas nas telas. Ideias extras em `docs/design/propostas-produto.md` (P-14).

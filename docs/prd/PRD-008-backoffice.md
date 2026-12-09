# PRD-008 — Backoffice de gestão de contas

Área: `Backoffice` (telas finas em Filament, consumindo casos de uso de `Clinics`, `IdentityAccess` e, no futuro, `Subscriptions`). Sigla: `RN-BKO`.

> **Decisão do dono do produto (2026-12-09):** não haverá admin dentro da plataforma. As contas das clínicas são geridas por um backoffice à parte, acessível só por senha **e** a partir de IPs autorizados.

## 1. Objetivo

Dar à equipe que opera o OdontoApp um lugar para criar e administrar as contas das clínicas, **sem** acesso aos dados de pacientes e sem qualquer porta de entrada pela aplicação das clínicas.

## 2. Quem usa

**Operador do backoffice**: pessoa da equipe do OdontoApp. Não é usuário de nenhuma clínica, e um usuário de clínica não vira operador.

## 3. Regras de acesso

| ID | Regra | Status |
|---|---|---|
| RN-BKO-001 | O backoffice roda num **endereço próprio** (subdomínio separado), com sessão, cookie e tabela de usuários próprios (operadores). Uma sessão da aplicação das clínicas nunca vale no backoffice, nem o contrário. | Nova |
| RN-BKO-002 | Só aceita requisições de **IPs ou faixas autorizados** (lista de permissões). A verificação é feita na borda (proxy) **e** na aplicação. Requisição de IP não autorizado recebe 404, sem revelar que o backoffice existe. | Nova |
| RN-BKO-003 | A lista de IPs autorizados é configuração de infraestrutura (variável de ambiente / cofre), alterada só por deploy, e não por tela. Lista vazia = ninguém entra (falha fechada). | Nova |
| RN-BKO-004 | O IP considerado é o IP real do cliente, lido só de proxies confiáveis declarados (nunca de um cabeçalho `X-Forwarded-For` arbitrário). | Nova |
| RN-BKO-005 | Login por e-mail e **senha forte** (mínimo 12 caracteres, fora de listas de senhas vazadas). | Nova |
| RN-BKO-006 | 5 tentativas erradas bloqueiam o operador por 15 minutos; todas as tentativas (com IP) ficam registradas. | Nova |
| RN-BKO-007 | Sessão expira após 30 minutos de inatividade e dura no máximo 8 horas. | Nova |
| RN-BKO-008 | Operadores são criados, desativados e têm a senha redefinida **só por comando de linha** no servidor (`make backoffice-operator`), nunca por tela ou rota pública. | Nova |
| RN-BKO-009 | Segundo fator (TOTP) no login do operador. | Nova — **Em aberto** (Q-BKO-02; recomendado) |
| RN-BKO-010 | Toda ação do operador fica na auditoria: operador, IP, ação, conta afetada, motivo (quando exigido), data/hora. A auditoria do backoffice não pode ser editada nem apagada pela interface. | Nova |

## 4. Funcionalidades

| ID | Regra | Status |
|---|---|---|
| RN-BKO-019 | **Aprovar ou recusar** os cadastros feitos pelo site, e gerir os **planos de assinatura** (criar, editar, versionar, desativar) e as trocas de plano pedidas pelas clínicas. Regras no [PRD-009](PRD-009-assinaturas.md). | Nova (D-005) |
| RN-BKO-020 | **Criar conta**: dados da clínica (RN-IAM-002), plano de assinatura, nome e e-mail do titular. A conta já nasce aprovada por quem criou; o titular recebe convite para definir a senha (RN-ASS-025). | Nova |
| RN-BKO-021 | **Listar e buscar contas** por nome, CPF/CNPJ, e-mail do titular e situação (ativa, suspensa, encerrada), com indicadores de uso: número de usuários, de pacientes, de agendamentos no mês e armazenamento usado. | Nova |
| RN-BKO-022 | **Editar dados cadastrais** da conta. | Nova |
| RN-BKO-023 | **Suspender** e **reativar** conta, com motivo obrigatório (RN-IAM-005). Suspender encerra as sessões ativas dos usuários da conta. | Nova |
| RN-BKO-024 | **Encerrar** conta (com motivo e confirmação digitando o nome da conta): bloqueia o acesso em definitivo, mantém os dados pelo prazo legal e inicia o fluxo de exportação/devolução de dados à clínica. | Nova — **Em aberto** (Q-BKO-03) |
| RN-BKO-025 | **Reenviar convite** ao titular e **trocar o titular** da conta para outro usuário ativo da mesma conta (motivo obrigatório). | Nova |
| RN-BKO-026 | **Dados de referência da plataforma**: feriados nacionais, estaduais e municipais por ano (PRD-003, RN-AGE-040) e o modelo de dados iniciais copiado para contas novas (procedimentos, modelos de evolução, exames, receitas). | Nova |
| RN-BKO-027 | O backoffice **não mostra** dados de pacientes, prontuário, agendamentos ou valores individuais. Vê só contagens e totais agregados por conta. | Nova (LGPD) |
| RN-BKO-028 | O backoffice **não** permite "entrar como" um usuário da clínica (impersonação). | Nova — **Em aberto** (Q-BKO-04) |
| RN-BKO-029 | **Faturas**: listar por conta e por situação (abertas, vencidas em carência, inadimplentes, pagas); registrar pagamento; cancelar ou dar desconto com motivo; prorrogar período de teste; editar as instruções de pagamento enviadas às clínicas. Regras no PRD-009 §5 a §7. | Nova (D-007, D-008, D-009) |
| RN-BKO-030 | Painel do backoffice: pedidos pendentes, contas em teste (com fim próximo), faturas vencidas em carência, contas inadimplentes e receita prevista do mês. | Nova |

## 5. Critérios de aceite

- CA-BKO-001: requisição ao backoffice de IP fora da lista responde 404, inclusive na tela de login.
- CA-BKO-002: requisição com `X-Forwarded-For` forjado, vinda de um proxy não confiável, é avaliada pelo IP de conexão e recusada.
- CA-BKO-003: com a lista de IPs vazia, nenhuma requisição é aceita.
- CA-BKO-004: o cookie de sessão da aplicação das clínicas não autentica no backoffice (e vice-versa).
- CA-BKO-005: depois de 5 senhas erradas, a sexta tentativa, mesmo correta, é recusada por 15 minutos.
- CA-BKO-006: suspender uma conta encerra a sessão de um usuário logado nela; a próxima requisição dele responde `ACCOUNT_SUSPENDED`.
- CA-BKO-007: não existe rota HTTP para criar operador.
- CA-BKO-008: nenhuma tela ou ação do backoffice consulta tabelas dos módulos `Patients`, `ClinicalRecords`, `Scheduling` ou `Receivables` (teste de arquitetura: o backoffice só usa `Contracts` de consultas agregadas).

## 6. Questões em aberto

- ~~Q-BKO-01~~: respondida pela D-005. Há cadastro no site, mas a conta só é ativada com aceite no backoffice; o backoffice também pode criar contas.
- **Q-BKO-02**: Exigir TOTP (2FA) dos operadores, além de senha e IP? Recomendado: um IP de escritório vazado ou uma VPN compartilhada não deveriam bastar.
- **Q-BKO-03**: O que acontece com os dados de uma conta encerrada? (Exportação entregue à clínica, prazo de guarda, depois anonimização.)
- **Q-BKO-04**: Suporte precisa ver a tela como o cliente vê? Se sim, só com autorização explícita do titular, por tempo limitado e auditada.

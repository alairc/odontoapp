# PROGRESS

## Handoff

- **Fase atual:** 1 — Fundação técnica, **concluída** na branch `feat/fase-1-fundacao` (8 etapas do `prompt-fase-1-fundacao.md`, cada uma com commit). Sem push e sem PR: só com autorização do dono do produto.
- **Onde parou (2026-12-11):** etapa 8 (front-end) concluída e commitada. O que ela entregou:
  - `frontend/`: workspace npm (`package-lock.json` versionado; `.npmrc` com `save-exact`, `engine-strict`, `min-release-age=14` e as exceções do T-055), ESLint (proíbe `fetch` fora do `api-client` e `localStorage`/`sessionStorage`, com autoteste), `tsc --noEmit`, Vitest (projetos `api-client`, `ui`, `app`, `tooling`).
  - `packages/api-client` (`createApiClient` sobre `openapi-fetch`, cookie de mesma origem, `X-XSRF-TOKEN`, `ApiError` a partir do problem+json); `packages/ui` (tokens da D-026 em `tokens.ts` e no `@theme` de `styles.css`, IBM Plex Sans servida pelo build, `Button`, contraste WCAG AA testado); `app` (TanStack Router com rotas no código, TanStack Query, 401 → `/entrar`, 402 → `/conta-suspensa`, telas provisórias); `site` (multi-page, sem JS); `e2e` (Playwright contra a imagem `prod`).
  - `docker/frontend/` (Dockerfile `dev` → `ci` → `build` → `prod` (nginx com CSP e proxy) e `e2e`); serviços `frontend`, `frontend-site` (profile `frontend`), `web` e `e2e` (profile `e2e`); alvos `npm`, `front-install`, `front-dev`, `front-test`, `front-build` e `e2e`, todos no `make ci`.
  - **Verificado:** `make front-test` (61 testes Vitest), `make front-build` (as classes do `packages/ui` saem no CSS do `app` e do `site` pelo `@source`; o `index.html` do site não tem `<script>`), `make e2e` (7 testes: CSP exata do ADR-0006 §6, console sem erro, fonte carregada de fato, proxy `/api/v1` com problem+json, site sem JS), `make ci` e `CI=1 make ci` verdes.
- **Porta 8080 ocupada nesta máquina:** o container `ordersystem`, de outro projeto, usa a 8080 do host. Com ele no ar, `make up`, `make e2e` e `make ci` falham no nginx ("port is already allocated"). Nesta sessão rodei com `HTTP_PORT=8081 make …`, sem mudar o `.env`. Para não repetir, o dono do produto pode pôr `HTTP_PORT=8081` no `.env` local (a variável já existe, T-009). Na CI isso não acontece: o `compose.ci.yaml` não publica portas.
- **Fase 2 iniciada (2026-12-11)** na branch `feat/fase-2-identidade-clinicas`, criada a partir da `feat/fase-1-fundacao` (sem push; a fase 1 ainda não foi para a `main`). O dono do produto aceitou o plano e as propostas: D-027 a D-033. Entregas, uma por commit, cada uma com `make ci` verde: (1) `Clinics`; (2) `IdentityAccess`: usuários, convite, login; (3) `Authorizer` (ADR-0015); (4) base do backoffice (ADR-0016); (5) telas do backoffice para contas; (6) telas do app (depende dos protótipos: avisar antes).
- **Entrega 1 (`Clinics`) concluída:** agregado `Clinic` (contratante PJ/PF e perfil com dois endereços, fuso, e-mail da nota), schema `clinics` com RLS, `RegisterClinic` (grava conta, evento `clinics.clinic_registered.v1` e auditoria dentro do tenant da conta nova, T-064), códigos de erro no `docs/api/erros.md`. Helpers de teste: `Tests\Support\Clinics\ClinicInput` (dados fictícios + `register()`) e `Tests\Support\Tenancy\InTenant`.
- **Entrega 2 (`IdentityAccess`) concluída (2026-12-12):** agregados `User` (titular, Profissional, Colaborador; cor de agenda e CRO só do profissional) e `Invitation` (link de uso único, 72 h, só o hash do token no banco); schema `identity` com RLS `tenant_isolation` na mesma migration; funções `SECURITY DEFINER` para login, sessão, e-mail em uso e convite (ADR-0004 §5, T-069); casos de uso `InviteTitular`, `InviteUser`, `InspectInvitation`, `AcceptInvitation` (evento `identity.user_joined.v1` + auditoria), `LogIn`, `LogOut`, `ChangePassword`, `GetCurrentUser`, `IssueCaptcha`; login SPA com Sanctum 4.5.0 na sessão `web`; limite por e-mail + IP e captcha *proof-of-work* (D-032); sessão de 4 h; conta não ativa barrada pela porta `AccountStatusReader` (adaptador `AlwaysActiveAccountStatus`, D-033); fuso da clínica pelo contrato `Clinics\Contracts\ClinicDirectory` (T-068). Rotas em `/api/v1`: `GET auth/captcha`, `POST auth/login`, `POST auth/logout`, `POST invitations/inspect`, `POST invitations/accept`, `GET me`, `PUT me/password`. Códigos de erro no `docs/api/erros.md`. Helpers de teste em `tests/Support/IdentityAccess` (`IdentityInput`, `Violated`, `Captcha`, `RecordingInvitationMailer`, `RecordingSessionAuthenticator`, `FixedAccountStatus`).
- **Pontos para o dono do produto confirmar:** T-061 (documento único na plataforma toda, sem `clinic_id` no índice) e T-066 (suspender/reativar vai para a fase 3, com o `Subscriptions`), ainda sem resposta. Novos, da mesma natureza: T-069 (política `owner_lookup` só para o dono da tabela) e T-070 (e-mail e hash do token únicos na plataforma, sem `clinic_id`).
- **Alertas do `composer audit` (já existiam antes da entrega 2):** 12 avisos, todos de dependências que já estavam fixadas: `guzzlehttp` (baixo) e `laravel/framework` 13.44.1 (médios). Um deles, "IP spoofing" (corrigido na 13.45), toca o limite de login por IP. **Recomendação:** subir o Laravel para a 13.46 num commit à parte, com exceção de segurança no estilo do T-004 se ela ainda não tiver 14 dias. Não fiz nesta entrega para não misturar escopo.
- **Próximo passo concreto:** entrega 3, `Authorizer` (ADR-0015). (1) Catálogo de permissões do PRD-001 §2.3 e concessão de todas a todo usuário novo (RN-IAM-021), ouvindo `identity.user_joined.v1` ou no próprio `AcceptInvitation`; (2) `Authorizer` chamado em todo caso de uso, com `#[NoPermissionRequired]` nos que não pedem permissão (`LogIn`, `LogOut`, `InspectInvitation`, `AcceptInvitation`, `GetCurrentUser`, `ChangePassword`, `IssueCaptcha`) e checagem de operador para `RegisterClinic` e `InviteTitular` (chamados pelo backoffice); (3) rota `POST /api/v1/users/invitations` para o `InviteUser`, com `users.create`; (4) D-031 (titular × Profissional na gestão de permissões); (5) `reasons[]` no problem+json; (6) o `CrossTenantProbe` passa a criar usuários reais das duas clínicas, com permissão, no lugar do `TestMember`.
- **Duas sessões na etapa 6:** em 2026-12-10, duas sessões trabalharam na etapa 6 ao mesmo tempo, na mesma pasta e na mesma branch. A outra fez o commit `8096879` (schema `shared`, `failed_jobs`, `TestCase` migrando como `odonto_migrator`), que entrou levando junto o `IntegrationEvent.php` desta sessão. Depois ela foi para a worktree `~/Documentos/projetos/odontoapp_refact-etapa6`, branch `feat/fase-1-etapa-6` (commits `e5d5914` e `36b410c`), e parou. Esta sessão terminou a etapa sozinha, aproveitando o `8096879` e, da outra branch, só a ideia de reaplicar `app.clinic_id` ao reconectar (T-039). A branch `feat/fase-1-etapa-6` ficou **só para consulta**: não fazer merge. Apagar a worktree, a branch e os volumes `odontoapp_etapa6_*` é decisão do dono do produto.
- **Próximo passo concreto:** terminar a etapa 8: (1) corrigir o teste de tokens acima; (2) `make front-build` e conferir o build do `app` e do `site` (Tailwind enxergando as classes do `ui` pelo `@source`); (3) `make e2e` (aliases `app.odonto.test`/`www.odonto.test` do serviço `web`; conferir CSP sem violação no console e a fonte carregando); (4) `make ci` e `CI=1 make ci` verdes, depois `make up`; (5) commit, checklist e histórico. Depois da etapa 8, parar e propor o plano da fase 2 (roteiro, seção final).
- **Para quem criar rota de API com parâmetro de recurso (fase 2 em diante):** registrar a fixture em `tests/Support/Isolation/CrossTenantFixtures.php` (chave `"MÉTODO uri"`); sem ela, o teste RN-IAM-001 falha. Hoje o probe autentica com `TestMember`; quando existir o usuário do `IdentityAccess` e o `Authorizer`, o probe passa a criar o usuário real das duas clínicas, com permissão para a rota (senão a resposta seria 403, não 404).
- **Ficou de fora da etapa 6:** `reasons[]` do problem+json (ADR-0002 §3), que entra com o `Authorizer` (ADR-0015); limpeza dos eventos publicados do outbox (retenção, decidir com o primeiro módulo); `GRANT` do `odonto_backoffice` no schema `shared` (fase 2, ADR-0016). O teste que percorre as rotas da API entrou na etapa 7.
- **Ficou de fora da etapa 7:** visões com `clinic_id` (`security_invoker`) e visões materializadas, que não têm RLS: o `RlsCoverageTest` só olha tabelas e partições; decidir junto com as visões de contagem do backoffice (fase 2, ADR-0016). O teste de `permission denied` do `odonto_backoffice` com consulta real espera os schemas dos módulos existirem; até lá, o catálogo prova que não há `GRANT`.
- **Mutation:** os mutantes que sobram são constantes de classe (não executáveis, o Pest os marca como "uncovered") ou equivalentes (`(int)` sobre valor já inteiro; `$b > 0` × `$b >= 0` com `$b = 0`). Na etapa 6 sobraram mais 4, também equivalentes; na entrega 1 da fase 2, mais 3 (`(string)` e `(int)` sobre valor já do tipo, `releaseEvents()` sem efeito visível no `RegisterClinic`); na entrega 2, os do `IdentityAccess` são casts sobre valor já do tipo, `markPersisted()`/`releaseEvents()` sem efeito visível, o TTL do nonce usado no cache, `max(1, …)` que nunca chega a 0 com o bloqueio ativo, e passos redundantes de propósito no logout e no `refresh` (o `AuthenticateSession` do Sanctum já grava o hash da senha; `logoutCurrentDevice` e `invalidate` se cobrem) (`strval` sobre chave que já é texto, `?? ''` que cai em `INVALID` de qualquer jeito, `max(2)` do lote mínimo, `match(false)` sem cobertura). Não escrever teste artificial para eles. Classe nova do kernel entra no mutation com `mutates()` no arquivo de teste. O `make mutate` leva cerca de 5 min, porque cada mutante roda testes de banco.
- **Pendências conhecidas:** alvos ainda "não disponíveis": `openapi` (primeiro endpoint), `seed-demo` (primeiro módulo), `backoffice-*` e `account-legal-extract` (fase 2 / módulo Backoffice). `openapi-typescript` e a geração do `api-client` a partir do OpenAPI entram com o primeiro endpoint (T-056). Suíte vazia faz o Pest sair com erro ("No tests found"): `make test-unit` etc. só passam quando a suíte tiver teste; `make test` (todas) passa. O workflow do GitHub ainda não rodou: não houve push (só com autorização).
- **Design (em paralelo à fase 1):** identidade visual decidida (D-026), registrada em `docs/design/identidade-visual.md`. Protótipos feitos no canvas e aguardando revisão do dono do produto: página "Login e layout" (login, recuperação de senha, layout geral, estados de erro) e página "Agenda" (semana/dia com detalhe e mudança de status, novo agendamento/compromisso/bloqueio, horários do profissional, conflitos e regras). Q-AGE-02, 03, 04 e 06 ficaram fora, marcadas no canvas. Próximo passo: ficha do paciente, depois plano de tratamento, painel e inadimplência, site de planos e cadastro. Os tokens da D-026 já estão em `frontend/packages/ui` (etapa 8); as telas dos protótipos, não.
- **Protótipos só com aviso (dono do produto, 2026-12-11):** os protótipos ainda estão em validação. Nenhuma tela desenhada nos protótipos (login, layout, agenda e os próximos) vai para o código sem **avisar o dono do produto antes e esperar o ok**. A etapa 8 é só a base técnica do front (ferramental, tokens, telas provisórias); isso segue sem aviso.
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
| D-027 | 2026-12-11 | Q-IAM-02: um login pertence a uma só conta na v1. O usuário fica separado do vínculo com a clínica, para permitir várias contas depois | RN-IAM-019, PRD-001 §4 |
| D-028 | 2026-12-11 | Q-IAM-04: sem 2FA para usuários das clínicas na v1 (evolução futura, reaproveitando o TOTP do backoffice) | PRD-001 §4 |
| D-029 | 2026-12-11 | Q-IAM-05: sem filiais na v1; o `Actor` do ADR-0015 já prevê a unidade | PRD-001 §2.4 e §4 |
| D-030 | 2026-12-11 | Q-IAM-06: mantida a RN-IAM-026 (Colaborador sem `plans.change_responsible` não cria plano); revisão final no módulo TreatmentPlans | RN-IAM-026 |
| D-031 | 2026-12-11 | Q-IAM-07: só o titular altera permissões e tipo de outro Profissional; Profissionais seguem gerindo Colaboradores | RN-IAM-022, RN-IAM-024 |
| D-032 | 2026-12-11 | Captcha do login (RN-IAM-017) por desafio *proof-of-work* servido pela própria aplicação (sem script de terceiros), junto com o limite por e-mail + IP; a CSP do ADR-0006 não muda | RN-IAM-017 |
| D-033 | 2026-12-11 | Escopo da fase 2: a conta nasce pelo backoffice já ativa e sem plano; a situação da conta (RN-IAM-005) é lida por uma porta. Cadastro pelo site, aprovação, planos e faturas (Subscriptions, Q-ASS-04 e Q-ASS-11) ficam para a fase 3 | Handoff, RN-IAM-003, RN-BKO-020 |

## Versões fixadas

Política do ADR-0005: última estável publicada há pelo menos 2 semanas, tag exata. Conferidas em 2026-12-09 (corte: publicadas até 2026-11-25), nas fontes oficiais (php.net, postgresql.org, nodejs.org, GitHub releases, Packagist, Docker Hub).

| Componente | Versão | Publicada | Onde está fixada | Observação |
|---|---|---|---|---|
| PHP | 8.5.13 (FPM, Alpine 3.24) | 2026-11-19 | `docker/php/Dockerfile` | 8.6.0 existe, mas sem dependências estáveis (T-001) |
| Composer | 2.11.2 | 2026-11-10 | `docker/php/Dockerfile` | |
| phpredis / pcov / Xdebug | 6.3.0 / 1.0.12 / 3.5.3 | — | `docker/php/Dockerfile` | Xdebug desligado por padrão |
| Laravel (framework) | 13.44.1 | 2026-11-24 | `backend/composer.json` | Skeleton `laravel/laravel` 13.11.0 |
| Laravel Sanctum | 4.5.0 | 2026-11-11 | `backend/composer.json` | Entrega 2 da fase 2 (conferida em 2026-12-12: 31 dias, aceita Laravel ^13). Só o modo SPA (sessão), sem tokens pessoais |
| Laravel Horizon | 5.52.0 | 2026-11-16 | `backend/composer.json` | |
| Laravel Tinker | 3.2.0 | 2026-11-11 | `backend/composer.json` | |
| Pest / pest-plugin-laravel | 5.3.7 / 5.0.1 | 2026-11-16 / 2026-07-29 | `backend/composer.json` | PHPUnit vem do Pest |
| Collision / Mockery / Faker | 8.9.6 / 1.6.15 / 1.24.1 | — | `backend/composer.json` | |
| PostgreSQL | 19.0 (Alpine 3.24) | 2026-11-19 | `compose.yaml` | |
| Redis | 8.12.0 (Alpine 3.23) | 2026-11-22 | `compose.yaml` | 8.12.1 e 8.12.2 entram quando completarem 2 semanas |
| nginx | 1.30.7 (estável, Alpine 3.24) | 2026-11-18 | `compose.yaml` | |
| Mailpit | 1.34.0 | 2026-11-17 | `compose.yaml` | |
| Node | 26.13.1 LTS (Alpine 3.24) | 2026-11-10 | `docker/frontend/Dockerfile`, `frontend/package.json` (`engines`) | npm 11.20.0, o que vem na imagem |
| Larastan | 3.15.0 | 2026-11-11 | `backend/composer.json` | 3.16.0 (2026-12-04) ainda não tem 2 semanas |
| PHPStan | 2.3.7 | 2026-11-19 | `backend/composer.json` | Fixado à parte; 2.4.0 (2026-12-04) ainda não tem 2 semanas |
| Pint | 1.32.3 | 2026-11-11 | `backend/composer.json` | |
| pest-plugin-mutate | 5.0.2 | 2026-08-10 | via Pest 5.3.7 | Dependência do próprio Pest |
| actions/checkout | v7.0.1 (`3d3c42e5…`) | 2026-07-20 | `.github/workflows/ci.yml` | Fixada pelo SHA do commit |
| Runner do GitHub Actions | `ubuntu-24.04` | — | `.github/workflows/ci.yml` | Rótulo exato, nunca `ubuntu-latest` |
| Vite | 8.4.0 | 2026-11-26 | `frontend/package.json` | Etapa 8 (conferidas em 2026-12-10, corte 2026-11-26) |
| React / React DOM | 19.3.1 | 2026-10-14 | `frontend/app`, `packages/ui` | |
| TypeScript | 6.0.3 | 2026-04-16 | `frontend/package.json` | 7.0.2 existe, mas o `typescript-eslint` aceita só `<6.1.0` (T-056) |
| TanStack Router / Query | 1.170.46 / 5.108.4 | 2026-10-22 / 2026-11-23 | `frontend/app` | |
| Tailwind CSS (+ `@tailwindcss/vite`) | 4.3.5 | 2026-11-06 | `frontend/` | |
| Vitest / jsdom | 5.1.2 / 31.0.1 | 2026-11-25 / 2026-11-13 | `frontend/package.json` | Testing Library: react 16.3.3, dom 10.4.2, jest-dom 8.0.0, user-event 14.6.13 |
| ESLint / typescript-eslint | 10.15.0 / 8.74.0 | 2026-11-13 / 2026-11-23 | `frontend/package.json` | `@eslint/js` 10.0.1, `eslint-plugin-react-hooks` 7.1.1, `globals` 17.14.0 |
| Playwright | 1.65.1 (imagem `mcr.microsoft.com/playwright:v1.65.1-noble`) | 2026-11-13 | `frontend/e2e`, `docker/frontend/Dockerfile` | Pacote e imagem na mesma versão |
| openapi-fetch | 0.17.0 | 2026-02-11 | `packages/api-client` | `openapi-typescript` fica para o primeiro endpoint (T-056) |
| @fontsource/ibm-plex-sans | 5.3.0 | 2026-07-19 | `packages/ui` | Fonte servida pelo build (CSP) |

## Decisões técnicas (fase 1)

Decisões pequenas, tomadas durante a implementação, sem mudar ADR.

| ID | Decisão | Motivo |
|---|---|---|
| T-001 | PHP 8.5.13 em vez do 8.6.0 | O 8.6.0 (2026-11-19) cumpre o prazo, mas o Xdebug só tem 3.6.0alpha1 e o phpredis só 6.4.0 RC para ele; o ADR-0005 exige Xdebug no `dev` e dependências estáveis. 8.5 é o ponto de partida do próprio ADR. Rever quando Xdebug e phpredis tiverem versão estável para 8.6 |
| T-002 | Imagens com Alpine fixado na tag (`-alpine3.24`) | Reprodutibilidade. Alpine 3.25 (2026-12-03) ainda não tem 2 semanas |
| T-003 | `config.policy.cooldown` de 14 dias no Composer | Aplica a política de versões também às dependências transitivas na resolução (`composer update`) |
| T-004 | Exceção ao cooldown só para `nesbot/carbon` 3.15.2 | Todas as versões anteriores têm alerta de segurança (PKSA-4m8w-st5d-6d84, PKSA-f7y1-63y2-26n7). Correção de segurança vale mais que a idade mínima; a exceção é presa à versão exata e tem o motivo no `composer.json` |
| T-005 | Um único `.env` na raiz, gerado por `make setup` com segredos aleatórios | Alimenta o Compose e os containers (`env_file`); sem `.env` dentro de `backend/`. `backend/.env.testing` é versionado vazio, só para o Laravel não procurar um `.env` inexistente nos testes |
| T-006 | Testes sobrescrevem `$_ENV` **e** `$_SERVER` no `phpunit.xml` | O container já exporta `DB_DATABASE=odonto`; sem isso os testes caíam no banco principal (pego pelo `DatabaseEnvironmentTest`) |
| T-007 | nginx não serve arquivo nenhum do disco: toda requisição vai para `public/index.php` | Não existe área pública de arquivos (S-04) |
| T-008 | Removidos do skeleton: front (Vite/Tailwind), `welcome`, `User` + migrations padrão, `laravel/pail`, `laravel/pao`, `CLAUDE.md`/`AGENTS.md` do Laravel Boost | Front fica em `frontend/` (ADR-0006); usuário é do módulo `IdentityAccess` (fase 2); o `CLAUDE.md` do skeleton manda instalar PHP no host, contra o ADR-0005. O provider de autenticação fica como marcador (`identity.users`) até a fase 2 |
| T-009 | Mailpit publicado na porta 8026 do host (8080 para o nginx) | A 8025 já é usada por outro projeto na máquina de desenvolvimento; as duas portas são configuráveis no `.env` |
| T-010 | Larastan analisa `app`, `src`, `bootstrap/app.php`, `config`, `database`, `routes` e `tools`; não analisa `tests` | Closures do Pest usam `$this` dinâmico. Os `env()` de `config/` ganharam conversão explícita para `string` em vez de ficar fora da análise |
| T-011 | Pint com preset `laravel` + `declare_strict_types`, `strict_comparison`, `strict_param` | Tipos estritos e comparação estrita em todo arquivo PHP, verificados pelo `make lint` |
| T-012 | Cobertura por camada em `backend/tools/coverage-gate.php` (lê o Clover); mutation pelo `--mutate` do Pest com `covers()`/`mutates()` | O `--min` do Pest só mede o global. Os dois alvos existem (`make coverage`, `make mutate`) e entram no `make ci` na etapa 5, quando houver domínio para medir |
| T-013 | Teste nomeado por regra usa `test('RN-…: …')`, não `it()` | O `it()` prefixa "it" no nome e quebra a regra "o nome começa pelo ID". O `check-rn-coverage.sh` aceita `it`, `test` e `describe` para não depender disso |
| T-014 | `check-rn-coverage.sh` em `sh` POSIX, rodando no container do backend com `scripts/` montado só leitura | Nada roda no host além de Docker e `make`; a imagem é Alpine (BusyBox, sem bash) |
| T-015 | Painel do Horizon fechado em todos os ambientes, inclusive `local` (teste `D-002`) | Mostra payloads de jobs de todas as contas; o Horizon liberava o `local` por padrão. Expor no backoffice é decisão da fase 2 (ADR-0016) |
| T-016 | nginx resolve `app` pelo DNS do Docker a cada requisição (`resolver 127.0.0.11`) | Bug pego pelo `make ci`: depois de recriar o `app`, o nginx guardava o IP antigo e respondia 502 |
| T-017 | `make images-check` no início do `make ci` | Cumpre o ADR-0005 ("nenhuma imagem com `latest`"); também recusa imagem sem tag |
| T-018 | Workflow com `permissions: contents: read`, `persist-credentials: false` e ação fixada por SHA | Menor privilégio; tag de ação é mutável, SHA não |
| T-019 | `config/modules.php` = `shared` + `modules` (`Nome => [schema, provider]`), lido por `App\Modules\ModuleRegistry` (PHP puro, em `app/`) | Uma só leitura para o `search_path` (gerado: schemas dos módulos, `shared`, `public`), o `ModulesServiceProvider` (provider e migrations de cada módulo) e os testes de arquitetura, que rodam sem Laravel |
| T-020 | Migrations ficam em `src/<Modulo>/Infrastructure/Migrations`; `database/migrations` fica vazio (teste); tabela de controle em `public.migrations` | Cada schema tem dono; a tabela do framework não cai no schema de um módulo pelo `search_path` |
| T-021 | Toda tabela citada no Query Builder, em `Schema::` e no `->on()` de FK é qualificada com o schema do próprio módulo; `foreignId()`/`constrained()` proibidos | Torna verificável o "sem FK e sem JOIN entre schemas": o `search_path` nunca decide. Limite: nome vindo de constante só é checado pela regra de schema alheio |
| T-022 | Migrations não usam `float`/`double`/`decimal`/`numeric`/`money`, `timestamp` sem fuso, `id()`/`serial`/`identity`/`gen_random_uuid()` nem `enum` | Regra 4 do `CLAUDE.md` e D-04 verificadas por teste. Coluna `time` (hora local, ex.: grade da agenda) é permitida |
| T-023 | Regras de dependência por camada seguem a tabela do ADR-0001; VOs ficam em `<Modulo>\Domain\ValueObject` (final readonly por `arch()`); `Application` não usa banco (`DB`, `Illuminate\Database`) | O ADR não fixava o namespace dos VOs; sem convenção o teste não teria onde olhar |
| T-024 | Sem disco `public` (removido também no boot, porque o Laravel mescla os discos padrão), `links` vazio e `serve` desligado no disco `local` | O teste S-04 pegou o disco `public` voltando pela mescla do framework; o `serve` criaria uma rota servindo arquivos privados |
| T-025 | Detectores próprios (`SourceScanner` + `Rules`) com autoteste por fixtures, além do `arch()` do Pest | `arch()` só vê classes; `routes/`, `config/` e migrations anônimas ficariam de fora. O autoteste impede que um detector quebrado passe "verde por vazio" |
| T-026 | Teste técnico sem RN começa pelo ADR que o exige (`ADR-0001: …`); os antigos com `it()` foram renomeados | Mantém a regra "o nome começa pelo ID" também fora das RNs |
| T-027 | Kernel organizado em `Shared\Domain\{ValueObject, Time, Error, Aggregate, Event}`; `FrozenClock` fica em `Domain\Time`, ao lado da interface; `SystemClock` em `Infrastructure\Time` | O `FrozenClock` é PHP puro e será usado nos testes de todos os módulos; no `src/` ele também é medido por cobertura e mutation |
| T-028 | `Clock`: `now()` no fuso da clínica, `today()` (meia-noite local), `timeZone()`, `inTimeZone()`. Fuso padrão `America/Sao_Paulo` (RN-GER-003). `FrozenClock` lê texto sem offset no fuso da clínica e só anda para a frente (`advance()`); `setTo()` move para qualquer instante. Bind no container fica para a etapa 6 | O fuso vem do `TenantContext`, que ainda não existe. Recuar com `advance()` costuma ser erro de teste |
| T-029 | VO inválido lança `DomainException` `BusinessRule` com código próprio (`CPF_INVALID`, `PHONE_INVALID`…); `ErrorKind::httpStatus()` guarda o mapa do ADR-0002; `Violations` junta as violações de vários campos e lança uma vez (`VALIDATION_FAILED`). Código malformado ou mensagem vazia é `InvalidArgumentException` (erro de programação). Catálogo em `docs/api/erros.md` | Uma só fonte para o status; "todas as violações de uma vez" (RN-GER-008) sem código repetido em cada caso de uso |
| T-030 | `Cnpj` aceita o formato alfanumérico da Receita (12 posições A–Z/0–9, DVs numéricos, valor = ASCII − 48), em vigor desde julho de 2026 | Clínica com CNPJ novo não conseguiria se cadastrar (D-011, D-013). Conferido com o exemplo oficial `12.ABC.345/01DE-35` |
| T-031 | `Phone`: DDD do plano da Anatel (67 códigos), fixo com 10 dígitos começando em 2–5, celular com 11 começando em 9; aceita máscara e `+55` | RN-PAC-004 pede "formato brasileiro" e só dígitos. Telefone fora disso no legado é tratado no ETL |
| T-032 | `Money`: centavos `int`, só BRL, faixa ±`PHP_INT_MAX` com verificação de estouro em soma e multiplicação. Sem `split`/`allocate` | Em PHP o `int` que estoura vira número fracionário em silêncio (o próprio D-04). Para onde vão os centavos da divisão é a Q-FIN-01, ainda aberta |
| T-033 | `Uuid` aceita só v7 (forma canônica, minúscula). `Uuid::generate(Clock)` usa o relógio e `random_bytes`; `Uuid::fromInstant()` é a versão determinística para teste | ADR-0001 §4 (IDs v7 da aplicação) sem o domínio ler a hora da máquina |
| T-034 | `PersonName`: normalização NFC, espaços colapsados, letras Unicode + espaço, apóstrofo, hífen e ponto, até 150 caracteres. `Email`: minúsculo, até 254 caracteres, domínio com ponto. `Cpf`, `Cnpj` e `Cep` aceitam só a máscara usual (`.`, `-`, `/`, espaço) | "Nome completo obrigatório" é regra de cada módulo, não do kernel. E-mail em minúsculo compara igual ao `citext` (RN-IAM-011) |
| T-035 | `AggregateRoot`: versão 0 = nunca salvo; o repositório grava com `WHERE version = :v` e chama `markPersisted()`; `assertVersion()` lança `VERSION_CONFLICT` (409); `recordThat()` recusa evento de outro agregado. `DomainEvent` guarda `occurredAt` em UTC | Lock otimista do ADR-0002 (`PATCH` → 409) com uma regra só |
| T-036 | `make ci` roda `coverage` (todas as suítes + gate de cobertura) no lugar de `test`, e `mutate` depois. Classes do kernel marcadas com `mutates()`. Listas constantes (DDDs, pesos do CNPJ) viraram regex e cálculo | Fecha a T-012. Constante de classe não é linha executável: o Pest não roda teste contra ela e a conta como "uncovered" |
| T-037 | `shared.outbox_messages`, `shared.inbox_processed` e `shared.audit_log` têm `clinic_id` e a política `tenant_isolation` (regra 8). O relay lê o outbox de todas as clínicas pela conexão `pgsql_system` (`odonto_system`, `BYPASSRLS`) e está listado em `config/system-jobs.php`. Novo teste de arquitetura: o nome `pgsql_system` só aparece em `config/database.php` e nas classes dessa lista (com autoteste por fixture) | Evento e auditoria carregam dado da conta; o relay cruza contas de propósito (ADR-0004 §4) |
| T-038 | As políticas usam `nullif(current_setting('app.clinic_id', true), '')::uuid` | Depois que a variável é definida na sessão, o PostgreSQL devolve `''` (e não `NULL`) ao limpá-la, e `''::uuid` dá erro. Com `nullif`, sem clínica não aparece linha e não há erro (falha fechada do ADR-0004). O `RlsCoverageTest` da etapa 7 deve aceitar essa forma |
| T-039 | `TenantContext` em `Shared\Application\Tenancy`, um por processo, sobre a porta `TenantSession` (`PostgresTenantSession` grava `app.clinic_id` na sessão). `enter` recusa trocar de clínica e também reentrar na mesma sem sair; `run()` sempre sai; `reapply()` reescreve a variável quando a conexão abre ou reconecta (`ConnectionEstablished`). O worker limpa o tenant no evento `Looping`, entre um job e outro | `JobProcessing` também dispara na fila `sync` dentro de uma requisição e apagaria o tenant dela. A reaplicação ao reconectar veio da branch de consulta `feat/fase-1-etapa-6` |
| T-040 | `Clock` no container = `TenantClock`, que lê o fuso do tenant a cada chamada e delega ao `SystemClock`. Fora de tenant, `America/Sao_Paulo` | O Laravel constrói o controller antes de rodar o middleware da rota: um relógio fixado na construção ficaria no fuso errado |
| T-041 | `IntegrationEvent` (interface) em `Shared\Domain\Event`: `name()` no formato `modulo.evento.vN` (verificado no publish e por `CHECK`), `eventId()`, `occurredAt()` e `payload()` em JSON. O outbox guarda também o fuso da clínica, para o job refazer o `Tenant` | Os eventos V1 ficam em `Contracts`, que só pode depender do domínio do `Shared` |
| T-042 | Relay: um `DeliverIntegrationEvent` por consumidor inscrito (`EventSubscriptions`, preenchido pelo provider de cada módulo), entrega "pelo menos uma vez". O job entra no tenant do evento, adota o `correlation_id` dele e passa pelo `InboxGuard`, que grava `(consumidor, evento)` e roda o consumidor na mesma transação. `outbox:relay` agendado a cada 5 s | Falha do consumidor desfaz o registro no inbox e permite nova tentativa; repetição não muda o estado |
| T-043 | problem+json: `type` = `about:blank`, `title` em pt-BR pelo status, `violations` sempre presente. A violação de Form Request tem como código o nome da regra (`REQUIRED`, `EMAIL`…); regra em objeto vira `INVALID`. Todo 5xx que não seja 503 vira `INTERNAL_ERROR`, sem mensagem. Vale para `api/*` e para quem pede JSON. `DomainException` não é reportada, exceto `Unavailable`. Tabelas de status em `match`, não em constante (mesmo motivo da T-036) | RFC 9457 permite título traduzido; o front traduz pelo `code`. `reasons[]` fica para o `Authorizer` |
| T-044 | `X-Correlation-Id`: aceita do cliente só um UUID (qualquer versão, guardado em minúsculas); fora isso, gera um v7. Fica no `Context` do Laravel, que o põe em toda linha de log e em todo job despachado | Impede injetar texto nos logs. O navegador gera UUID com `crypto.randomUUID()` |
| T-045 | Testes de banco: o `TestCase` do commit `8096879` roda `migrate:fresh` como `odonto_migrator` uma vez por processo e esvazia as tabelas antes de cada teste (sem transação envolvendo o teste). As tabelas só de teste ficam no schema `testing`, criado por `tests/Support/Migrations`. `LOG_CHANNEL=null` no `phpunit.xml` | O relay e os testes de concorrência usam outra conexão, que não veria linha sem commit. Sem log no stderr durante os testes de erro 500 |
| T-046 | Colunas de instante do outbox, do inbox e da auditoria em `timestamptz(6)` | O `timestampTz()` do Laravel 13 cria `timestamptz(0)`, que arredonda para segundos: a ordem do outbox e o instante da auditoria perderiam precisão |
| T-047 | `FailedJobStore` (subclasse do failer `database-uuids`) lista por `failed_at` | `shared.failed_jobs` não tem a coluna `id` (sem ID gerado pelo banco); o failer padrão ordena por ela e quebraria o `queue:failed` |
| T-048 | `lang/pt_BR/validation.php` só com as regras de forma mais comuns; as outras entram quando forem usadas | As mensagens de `violations[]` precisam sair em pt-BR; o Laravel não traz pt-BR |
| T-049 | `ProblemDetails`, middlewares e o `ResolveTenant` ficam em `Shared\Interfaces\Http`. O `ProblemDetails` não trata `ModelNotFoundException` nem `AuthorizationException`: o handler do Laravel já os converte em erro HTTP antes | Regra de camadas: `Interfaces` não usa `Illuminate\Database` |
| T-050 | O `RlsCoverageTest` aceita uma única forma de política: `tenant_isolation` permissiva, `FOR ALL`, `TO public`, com `USING` e `WITH CHECK` explícitos e iguais a `clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid` (comparação com o texto que o PostgreSQL devolve em `pg_policies`). A forma sem `nullif` do ADR-0004 é recusada | Sem `nullif`, a consulta dá erro depois que a clínica é limpa (T-038). Uma forma só deixa a regra verificável pelo catálogo |
| T-051 | Toda tabela com `clinic_id` exige `clinic_id uuid not null`, e qualquer outra política permissiva nela é recusada (as restritivas são aceitas) | Políticas permissivas somam com `OR`: uma extra (`using (true)`) anularia o isolamento |
| T-052 | Sem helper PHP para gerar o SQL da RLS: cada migration escreve a política por extenso | Montar o SQL com o nome da tabela interpolado cairia no gate S-03; o `RlsCoverageTest` já confere o texto exato |
| T-053 | S-02 por rota: `CrossTenantProbe` + registro de fixtures por `"MÉTODO uri"` em `tests/Support/Isolation`. Vale para toda rota `api/*` com parâmetro. Além do 404 para a outra clínica, a mesma chamada da clínica dona precisa ter sucesso | Sem a chamada da dona, uma rota que sempre responde 404 passaria sem provar nada |
| T-054 | RN-IAM-001 entra em `scripts/rn-required.txt` já na fase 1 | É regra transversal decidida (S-02) e o teste gerado por rota já existe; a cobertura passa a ser cobrada desde agora |
| T-055 | Front: `min-release-age=14` no `.npmrc` (política de versões também nas transitivas, como o T-003). Exceção de segurança: `cross-spawn` 7.1.1 e `minimatch` 11.0.10 em `overrides` exatos e em `min-release-age-exclude` | As versões dentro do prazo têm alertas (GHSA-ghv9-86vm-4v8m, GHSA-m6qr-m48x-3xhh, GHSA-w3gc-668g-rf8f, GHSA-3924-r96c-gp9w); mesma lógica do T-004. Rever quando passarem de 14 dias |
| T-056 | TypeScript 6.0.3 (não 7.0.2) e `openapi-typescript` adiado para o primeiro endpoint | O `typescript-eslint` 8.74 aceita só TypeScript `<6.1.0`; o `openapi-typescript` 7.13 pede TypeScript 5 e só tem uso quando houver OpenAPI (`make openapi` também está pendente) |
| T-057 | Imagem `prod` do front: nginx com os estáticos, a CSP exata do ADR-0006 §6 (mais `nosniff` e `Referrer-Policy`), proxy de `/api/v1` e `/sanctum/csrf-cookie` (no site, só `/api/v1/public/`), `index.html` sem cache e `/assets/` imutável. O E2E roda contra ela | ADR-0005 §3 admite Caddy/nginx; usar a mesma imagem de produção no E2E testa a CSP e o proxy de verdade |
| T-058 | Rotas do app no código (TanStack Router sem o plugin de rotas por arquivo); React Hook Form entra com o primeiro formulário | Menos geração de código na fundação; a tipagem das rotas é a mesma |
| T-059 | Teste que lê arquivo do próprio pacote usa `node:fs` a partir de `import.meta.dirname`, não `import … ?raw` | No Vitest, o import de `.css` passa pelo pipeline de CSS e o `?raw` volta vazio: o teste D-026 dos tokens falhava sem motivo real |
| T-060 | O E2E prova que a IBM Plex Sans **carregou**: face com `FontFace.status = loaded` (app e site) e o `.woff2` servido de `/assets/` com 200 (app). Conferir só o `font-family` declarado não basta | Com o arquivo bloqueado pela CSP ou ausente, o navegador cai no `system-ui` e o `font-family` continua igual: o teste passaria sem a fonte |
| T-061 | `clinics.clinics` tem `clinic_id` como chave primária e índice único só no documento (CNPJ/CPF), sem `clinic_id`. **A confirmar com o dono do produto** | É o cadastro das próprias contas: a RN-ASS-022 pede um documento por conta na plataforma toda, e com `clinic_id` no índice a regra não valeria. O ADR-0004 §1 ("`clinic_id` em todo índice único") mira os dados de negócio de cada conta. A RLS continua: cada clínica só vê a própria linha |
| T-062 | `Address`, `StateCode` e `FreeText` ficam em `Clinics\Domain\ValueObject`, não no `Shared`. Cidade é texto; a tabela de municípios entra com os feriados (RN-AGE-040) | Só o `Clinics` usa endereço por enquanto. Quando o `Patients` precisar, o VO sobe para o `Shared` (ADR-0001 §6 já prevê o VO `Address`) |
| T-063 | `Violations::collectAll()` no `Shared`: junta as violações de um VO composto mantendo os campos que ele já nomeou | O `collect('')` prefixava o campo com ponto (`.legal_name`); VOs com vários campos (`Contractor`, `ClinicProfile`) já devolvem todas as violações com nome |
| T-064 | `RegisterClinic` gera o `clinic_id` e grava a conta, o evento `clinics.clinic_registered.v1` e a auditoria **dentro do tenant da própria conta nova**, numa transação | Assim a linha passa pelo `WITH CHECK` da RLS no papel `odonto_app`, sem papel com `BYPASSRLS`. Quem chama (o backoffice, entregas 4 e 5) não precisa de tenant |
| T-065 | Logotipo da conta (RN-IAM-002) fica para depois do ADR-0007 (armazenamento de arquivos) | Não há armazenamento privado de arquivos aceito ainda; sem ele, o logotipo cairia em `public/` (S-04) |
| T-066 | Suspender e reativar conta (RN-BKO-023) saem da entrega 5 e vão para a fase 3, com a máquina de situações do `Subscriptions`. **A confirmar com o dono do produto** | Pela D-033 e pelo PRD-009 §8, a situação da conta é do `Subscriptions`. Fazer a suspensão no `Clinics` agora criaria um segundo dono para a mesma situação |
| T-067 | Testes novos não declaram funções globais: helpers ficam em classes de `tests/Support` (`InTenant`, `ClinicInput`) | Os arquivos do Pest compartilham o escopo global; dois `asClinic()` derrubavam a suíte inteira ("Cannot redeclare function") |
| T-068 | O login obtém o fuso da clínica pelo contrato síncrono `Clinics\Contracts\ClinicDirectory` (`find(clinicId)`: id, nome fantasia e fuso), e não por uma projeção local de `clinics.clinic_registered.v1` | O backoffice cadastra a conta e convida o titular na mesma ação: a projeção teria uma janela em que o titular não entra (critério de consistência imediata do ADR-0001 §5). Sem cópia de dado, a troca de fuso vale na hora. Funciona sem tenant pela função `clinics.clinic_summary(uuid)`, que devolve só as três colunas |
| T-069 | Funções `SECURITY DEFINER` (dono `odonto_migrator`) leem as tabelas sob `FORCE ROW LEVEL SECURITY` por uma política `owner_lookup` `FOR SELECT TO CURRENT_USER USING (true)`. O `RlsCatalog` aceita política extra só se for `SELECT` e só para o dono da tabela (autoteste). **Para ciência do dono do produto** | Sem ela, a função não vê linha nenhuma. Um papel novo mudaria a tabela de papéis do ADR-0004 §4. O dono já pode desligar a RLS da própria tabela, então a política não amplia nada; o `odonto_app` continua só com `tenant_isolation` |
| T-070 | Índices únicos sem `clinic_id`: `identity.users.email` (`citext`, RN-IAM-011 e D-027) e `identity.invitations.token_hash`. **Para ciência do dono do produto** | Mesma natureza do T-061: a regra vale na plataforma toda (um login por e-mail; o token acha o convite antes de haver tenant) |
| T-071 | Senha com Argon2id (`config/hashing.php`). Nos testes, custo baixo (`ARGON_MEMORY=1024`, `ARGON_TIME=1` no `phpunit.xml`) | O bcrypt corta a senha em 72 bytes. O custo de produção vem do padrão do PHP |
| T-072 | O token do convite vai no corpo (`POST invitations/inspect` e `invitations/accept`), não na URL da API. O e-mail leva `{APP_URL}/convite/{token}` para o SPA, e é enviado na hora, sem fila | Fica fora dos logs de acesso e não é confundido com ID de recurso pelo `CrossTenantProbe`. O token não pode ficar no payload de uma fila |
| T-073 | Login e link de convite rodam sem o `ResolveTenant`: o caso de uso abre o tenant da conta que encontrou | A requisição nunca tem dois tenants; o tenant vem do dado resolvido no servidor, nunca de parâmetro (regra 8) |
| T-074 | Limite do login: bloqueio com 5 falhas em 60 s (início da janela exclusivo), captcha depois de 3 falhas em 15 min, memória de 15 min. Guardado no cache (Redis), com chave SHA-256 do e-mail (sem caixa e espaços) com o IP e instantes do `Clock`. O bloqueio responde 429 `TOO_MANY_REQUESTS` com `Retry-After` (exceção `LoginThrottled` traduzida no controller), sem `ErrorKind` novo | RN-IAM-017. O 429 já existe na borda; o `FrozenClock` testa as janelas sem `sleep`. Nem e-mail nem IP ficam em claro |
| T-075 | Captcha (D-032): desafio sem estado `v1.<nonce>.<expira>.<dificuldade>.<HMAC>` assinado com a `APP_KEY`, válido por 120 s, uso único (`Cache::add` do nonce). Dificuldade em `identity.captcha.difficulty` (padrão 16 bits, `CAPTCHA_DIFFICULTY`) | Nada guardado até o resgate; adulterar dificuldade ou validade quebra a assinatura. A CSP não muda: o navegador resolve com o próprio JS do app |
| T-076 | Sessão: `lifetime` 240 fixo em `config/session.php` (saiu o `SESSION_LIFETIME` do `.env.example`); troca de senha encerra as outras sessões pelo `AuthenticateSession` do Sanctum (hash da senha na sessão) e mantém a atual (`SessionAuthenticator::refresh`). A situação da conta é lida só no login, por enquanto | RN-IAM-018 não é configuração por ambiente. A leitura da situação a cada requisição entra com o `Subscriptions` (fase 3), junto com a tela de inadimplência |
| T-077 | Senhas comuns por lista local (`Infrastructure/Security/common-passwords.txt`), sem consulta a serviço de terceiros. Sem a lista, a checagem falha em vez de deixar passar | RN-IAM-012 sem mandar dado de senha para fora. A lista pode crescer sem mudar código |
| T-078 | `StateCode` subiu de `Clinics` para o `Shared` (UF do CRO), como o T-062 previa; `CREATE OR REPLACE FUNCTION` nas migrations de função | Dois módulos usam a UF. O `migrate:fresh` apaga tabelas mas mantém schemas e funções |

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
- [x] Etapa 2: estrutura do repositório, Dockerfile multi-stage, `compose.yaml`/`compose.ci.yaml`, Makefile, PostgreSQL com papéis e `odonto_test`
- [x] Etapa 3: gates de qualidade e CI (`make ci`): Pint, Larastan 8, cobertura de RNs, `images-check`, workflow do GitHub; cobertura e mutation configurados (valem a partir da etapa 5)
- [x] Etapa 4: `config/modules.php` + testes de arquitetura (camadas, fronteiras, S-01, S-03, S-04, S-05, D-04, relógio, colunas e schemas), com autoteste dos detectores
- [x] Etapa 5: shared kernel (`Uuid` v7, `Money`, `Cpf`, `Cnpj`, `Cep`, `Phone`, `Email`, `PersonName`, `Clock` + `FrozenClock` com fuso da clínica, `DomainException` + `ErrorKind`, `AggregateRoot`, `DomainEvent`); `coverage` e `mutate` no `make ci`
- [x] Etapa 6: infraestrutura transversal (`TransactionManager`, `EventPublisher`, outbox/inbox com relay `SKIP LOCKED` e `InboxGuard`, `AuditTrail`, `ProblemDetails`, `CorrelationId`, `TenantContext` + `TenantClock`, provider do `Shared`, `failed_jobs` no `shared`, S-01 do handler)
- [x] Etapa 7: prova da RLS (migration de exemplo, `RlsCoverageTest`, S-02 com `odonto_app`)
- [x] Teste de isolamento entre contas gerado por rota (S-02, RN-IAM-001): mecanismo pronto e provado em rotas de exemplo; cada rota nova registra sua fixture
- [x] Etapa 8: front-end (workspace npm, Vite + React + TS, ESLint, `tsc`, Vitest, Playwright no `make ci`)
- [x] `Authorizer` e backoffice movidos para a fase 2 (roteiro da fase 1, seção 2)

### Fase 2 — IdentityAccess, Clinics, Authorizer e backoffice
- [x] Questões Q-IAM decididas (D-027 a D-031), captcha (D-032) e escopo (D-033)
- [x] Entrega 1: módulo `Clinics` (agregado `Clinic` com os dados da RN-IAM-002, schema `clinics` com RLS, caso de uso `RegisterClinic`, evento `clinics.clinic_registered.v1`). Contrato `ClinicDirectory` fica para a entrega 2, quando o `IdentityAccess` precisar dele
- [x] Entrega 2: `IdentityAccess`: titular, convite, senha, login SPA, limite e captcha, sessão de 4 h, conta não ativa. Ficaram de fora: remover usuário (RN-IAM-015, entra com a tela de usuários e o `Authorizer`), recuperação de senha por e-mail (sem RN numerada; levar ao dono do produto), leitura da situação da conta a cada requisição (fase 3)
- [ ] Entrega 3: `Authorizer` e catálogo de permissões (ADR-0015)
- [ ] Entrega 4: base do backoffice (guard, IP, senha, TOTP, step-up, auditoria, comandos de operador)
- [ ] Entrega 5: telas do backoffice para contas (criar, listar, editar, reenviar convite, trocar titular; suspender/reativar vai para a fase 3, T-066)
- [ ] Entrega 6: telas do app (só com ok do dono do produto sobre os protótipos)

### Fase 3 em diante — Um módulo por vez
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
| Q-PAC-01 | Convênio do paciente deve vir das tabelas de preço? | 002 |
| Q-PAC-02 | Exigir responsável legal para menores? | 002 |
| Q-PAC-03 | Opções de gênero e estado civil | 002 |
| Q-PAC-05 | Foto do paciente? | 002 |
| Q-AGE-02 | Como "Lembrete" é usado hoje? | 003 |
| Q-AGE-03 | Permitir agendar no passado? | 003 |
| Q-AGE-04 | Impedir o mesmo paciente em duas agendas no mesmo horário? | 003 |
| Q-AGE-06 | Agendamento recorrente de paciente? | 003 |
| Q-AGE-07 | Lembretes automáticos na v1? | 003 |
| Q-PRO-01 | Tamanho máximo da evolução | 004 |
| Q-PRO-03 | Anamnese do paciente precisa de revisão? | 004 |
| Q-PRO-04 | Assinatura do paciente na anamnese? | 004 |
| Q-PRO-05 | Imprimir solicitação de exame? | 004 |
| Q-PRO-06 | Tamanho máximo de arquivo e cota | 004 |
| Q-PRO-07 | Assinatura digital ICP-Brasil / controle especial | 004 |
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
- 2026-12-09 — Fase 1, etapa 2: versões confirmadas e fixadas, decisões T-001 a T-009; Docker multi-stage, Compose, Makefile, init do PostgreSQL (4 papéis, `odonto_test`, extensões), Laravel 13.44.1 + Horizon + Pest; `make up` saudável e `make test` verde, inclusive com `compose.ci.yaml`.
- 2026-12-09 — Fase 1, etapa 3: Larastan 3.15.0 (nível 8, sem baseline), Pint 1.32.3, `check-rn-coverage.sh` + `rn-required.txt` vazio, `make ci` e workflow do GitHub; decisões T-010 a T-018 (inclui painel do Horizon fechado e correção do DNS do nginx). `make ci` verde local e com `CI=1`.
- 2026-12-10 — Fase 1, etapa 4: `config/modules.php`, `ModuleRegistry`/`ModulesServiceProvider`, `search_path` gerado; suíte Architecture (camadas, fronteiras, S-01/03/04/05, D-04, relógio, colunas, schemas) com autoteste por fixtures; disco `public` removido; decisões T-019 a T-026. `make ci` verde local e com `CI=1`.
- 2026-12-10 — Fase 1, etapa 5: shared kernel em `src/Shared` (VOs, `Clock`/`FrozenClock`/`SystemClock`, `DomainException`/`ErrorKind`/`Violations`, `AggregateRoot`, `DomainEvent`), catálogo `docs/api/erros.md`, `coverage` e `mutate` no `make ci`; decisões T-027 a T-036. `make ci` verde local e com `CI=1` (322 testes, mutation 96,8%).
- 2026-12-10 — Fase 1, etapa 6: infraestrutura transversal do `Shared` (outbox/inbox com relay `SKIP LOCKED` e `InboxGuard`, `AuditTrail`, `ProblemDetails`, `CorrelationId`, `TenantContext` + `TenantClock`, `SharedServiceProvider`, `shared.failed_jobs`), teste S-01 e regra de arquitetura do `pgsql_system`; decisões T-037 a T-049. Houve duas sessões em paralelo na etapa: o commit `8096879` veio da outra e levou junto o `IntegrationEvent.php` desta; a branch `feat/fase-1-etapa-6` ficou só para consulta. `make ci` verde local e com `CI=1` (473 testes, mutation 97,44%).
- 2026-12-10 — Fase 1, etapa 7: prova da RLS. Tabela de exemplo `testing.tenant_records`, `RlsCoverageTest` sobre o catálogo (com autotestes e verificação do `odonto_backoffice`), `TenantIsolationTest` (S-02 com `odonto_app`) e `TenantIsolationByRouteTest` (RN-IAM-001, gerado da lista de rotas); RN-IAM-001 obrigatória no `rn-coverage`; decisões T-050 a T-054. `make ci` verde local e com `CI=1` (499 testes; cobertura 98,75%, Domain + Application 100%; mutation 97,44%).
- 2026-12-11 — Fase 1, etapa 8 iniciada e interrompida a pedido do dono do produto, sem commit: workspace `frontend/`, Docker do front, alvos do Makefile e testes escritos; versões e decisões T-055 a T-058 registradas. Pendente: 1 teste do Vitest, `front-build`, `e2e` e `make ci`.
- 2026-12-11 — Fase 1, etapa 8 concluída: teste dos tokens lendo o CSS com `node:fs` (T-059), E2E provando que a fonte carrega (T-060); `front-build` com as classes do `ui` no `app` e no `site`; E2E contra a imagem `prod` (CSP exata, console limpo, proxy `/api/v1` com problem+json, site sem JS). **Fase 1 concluída.** `make ci` verde local e com `CI=1` (Pest 499 testes, cobertura 98,7%, Domain + Application 100%, mutation 97,44%; Vitest 61; Playwright 7). Porta 8080 do host ocupada por outro projeto: rodado com `HTTP_PORT=8081`.
- 2026-12-11 — Fase 2 iniciada: decisões D-027 a D-033 (Q-IAM-02 a 07, captcha próprio, escopo sem Subscriptions). Entrega 1: módulo `Clinics` (agregado, VOs de endereço e contratante, schema com RLS, `RegisterClinic` com outbox e auditoria), `Violations::collectAll()`; decisões T-061 a T-067. `make ci` verde (Pest 562 testes, cobertura 98,6%, Domain + Application 99,73%, mutation 96,74%; Vitest 61; Playwright 7).
- 2026-12-12 — Entrega 2 da fase 2: módulo `IdentityAccess` (usuários titular/Profissional/Colaborador, convite por link com hash do token, login SPA com Sanctum 4.5.0, limite por e-mail + IP e captcha *proof-of-work*, sessão de 4 h, conta não ativa barrada por porta), contrato `ClinicDirectory` no `Clinics`, `StateCode` no `Shared`; decisões T-068 a T-078. `make ci` verde (Pest 728 testes, cobertura 97,5%, Domain + Application 99,29%, mutation 92,77%; Vitest 61; Playwright 7; rn-coverage 11 RN).
- 2026-12-09 — Decisão D-026: identidade visual na direção A ("Clínico sóbrio"), escolhida entre três direções desenhadas em canvas; tokens em `docs/design/identidade-visual.md`.
- 2026-12-09 — Design: protótipos de login, recuperação de senha, layout geral e estados de erro (403, 404, conta não ativa, formulário, avisos, erro inesperado) na direção A.
- 2026-12-09 — Design: protótipos da agenda (PRD-003) na direção A: semana e dia, detalhe com transições de status (RN-AGE-030 a 036), novo registro nos três tipos, grade de horários com vigência (RN-AGE-006, 007, 021) e mensagens de conflito.

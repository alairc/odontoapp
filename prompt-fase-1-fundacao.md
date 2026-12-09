# Prompt — Fase 1: fundação técnica do OdontoApp

Você vai iniciar a implementação do OdontoApp, um SaaS para clínicas odontológicas, no repositório `~/Documentos/projetos/odontoapp_refact`. A fase 0 (diagnóstico do legado, regras de negócio e decisões de arquitetura) está concluída e documentada em `docs/`. Seu trabalho é a **fase 1: a fundação técnica**, sem nenhuma funcionalidade de negócio ainda.

## 1. Leia antes de escrever qualquer código

Nesta ordem:

1. `docs/PROGRESS.md`: fase atual, handoff, decisões do dono do produto (D-001 a D-025) e questões em aberto.
2. `docs/adr/README.md` e os ADRs **aceitos**: 0001, 0002, 0003, 0004, 0005, 0006, 0015 e 0016. Eles são a especificação técnica desta fase. Siga-os; se algo neles não funcionar na prática, pare e explique, não improvise outra solução.
3. `~/Documentos/projetos/odontoapp/referencia-refatoracao.md`: stack, camadas, testes de arquitetura, Makefile e regras invioláveis (§10). Onde um ADR do projeto diverge da referência, **vale o ADR** (ex.: Vite em vez de Next.js, backoffice em subdomínio próprio, sem testes de caracterização do legado).
4. `docs/diagnostico/mapa-de-contextos.md` (módulos e schemas), `docs/diagnostico/problemas-conhecidos.md` (falhas S-01 a S-11) e `docs/qualidade/plano-de-correcoes-e-testes.md` (que teste cobre cada falha).
5. Os PRDs só quando a tarefa pedir: PRD-001 (permissões, para o `Authorizer`) e PRD-008 (backoffice).

## 2. Entregas da fase 1, em ordem

**Antes da etapa 1:** rode `git status`. Se houver mudanças não commitadas em `docs/` na `main`, pare e peça ao dono do produto para commitá-las (elas são o fechamento da fase 0 e não devem entrar misturadas nos commits da fase 1). Com a árvore limpa, crie a branch `feat/fase-1-fundacao`.

Faça uma etapa por vez. Cada etapa termina com um commit e a atualização do `docs/PROGRESS.md`; a partir da etapa 3, também com `make ci` verde (nas etapas 1 e 2 ele ainda não existe; na etapa 2, o critério é `make up` subir todos os serviços saudáveis e `make test` rodar). **Pare ao fim de cada etapa e mostre o resultado** antes de seguir.

| Etapa | Entrega | Fonte |
|---|---|---|
| 1 | `CLAUDE.md` na raiz: ritual de sessão (ler PROGRESS, trabalhar, atualizar PROGRESS), regras invioláveis da referência §10 adaptadas aos ADRs e as regras da seção 4 deste prompt | Referência §10, ADRs |
| 2 | Estrutura do repositório (`backend/`, `frontend/`, `docker/`, `scripts/`), Laravel na última versão estável em `backend/`, Dockerfile multi-stage, `compose.yaml`, `compose.ci.yaml` e Makefile com os alvos do ADR-0005; PostgreSQL com extensões, papéis `odonto_migrator`, `odonto_app`, `odonto_backoffice`, `odonto_system` e banco `odonto_test` criados no init | ADR-0005, ADR-0004 §4 |
| 3 | Gates de qualidade: Pest (suítes do ADR-0003), Larastan nível 8 sem baseline, Pint, `scripts/check-rn-coverage.sh` com `scripts/rn-required.txt` vazio, `make ci` rodando tudo; workflow do GitHub Actions chamando `make ci`. Os gates de cobertura e mutation ficam configurados desde já, mas só passam a valer quando existir código em `Domain`/`Application` (etapa 5); registre isso no `PROGRESS.md` em vez de inventar código para atingi-los | ADR-0003, ADR-0005 |
| 4 | `config/modules.php` (ainda vazio ou só com `Shared`) e os testes de arquitetura gerados a partir dele, incluindo as regras de segurança: proibido `env()` fora de `config/` (S-05), proibido `loginUsingId` (S-01), proibido SQL bruto com valor interpolado (S-03; ex.: `DB::raw`, `whereRaw`, `selectRaw`, `statement` só com bindings, verificado por teste que analisa o código), proibido gravar arquivo em `public/` (S-04), proibido `now()` no domínio | ADR-0001, ADR-0003, plano de testes |
| 5 | Shared kernel com testes Unit: `Uuid` (v7), `Money`, `Clock` + `FrozenClock` (com fuso da clínica), `Cpf`, `Cnpj`, `Cep`, `Phone`, `Email`, `PersonName`, `DomainException` + `ErrorKind` (incluindo `PaymentRequired` → 402), `AggregateRoot`, `DomainEvent` | ADR-0001 §6, ADR-0002 §3 |
| 6 | Infraestrutura transversal com testes Integration/Feature: `TransactionManager`, `EventPublisher`, outbox/inbox (`shared.outbox_messages`, `shared.inbox_processed`, relay com `SKIP LOCKED`, `InboxGuard`), `AuditTrail`, `ProblemDetails` (`problem+json`), middleware `CorrelationId`, `TenantContext` gravando `app.clinic_id` na conexão | ADR-0001 §5, ADR-0002, ADR-0004 |
| 7 | Prova da RLS: migration de exemplo com `clinic_id` + política `tenant_isolation`, o `RlsCoverageTest` e o teste de isolamento entre clínicas (S-02), rodando com o papel `odonto_app` | ADR-0004, Conformidade |
| 8 | Front-end: workspace npm em `frontend/` com `app`, `site`, `packages/api-client` e `packages/ui` (Vite + React + TypeScript), proxy de mesma origem no dev, ESLint, `tsc`, Vitest e Playwright entrando no `make ci` | ADR-0006 |

O `Authorizer` (ADR-0015) e o backoffice (ADR-0016) **não** entram nesta sessão: dependem do módulo `IdentityAccess` e serão a próxima fase. Se terminar a etapa 8, pare e proponha o plano da fase 2.

## 3. Versões

A política (ADR-0005) é: última versão estável, publicada há pelo menos 2 semanas, com tag exata fixada (nunca `latest`, nunca `^`). As versões citadas na referência e nos ADRs são um ponto de partida e podem estar desatualizadas: **confirme cada uma** (PHP, Laravel, PostgreSQL, Redis, Node, Pest, Larastan, Vite, React, TypeScript, TanStack Router/Query, Tailwind, Vitest, Playwright) antes de fixar, e registre as versões escolhidas no `PROGRESS.md`.

## 4. Regras desta fase

- **Git:** o repositório já tem remoto (`origin`, GitHub) e está na `main`. Trabalhe na branch `feat/fase-1-fundacao` (ver seção 2); nada direto na `main`. Não faça push nem abra PR sem pedir. Este prompt está em `prompt-fase-1-fundacao.md` na raiz; não o altere.
- **Comandos só via Docker e `make`** depois da etapa 2. Não instale PHP, Composer, Node ou PostgreSQL no host.
- **Nenhum dado real:** não leia, copie nem inspecione nada de `~/Documentos/projetos/odontoapp/adminapp` além de código-fonte, e nunca `public/files/`, `storage/` ou `.env` do legado (há dados de pacientes). Dados de exemplo são sempre fictícios.
- **Segredos:** `.env` fora do git; `.env.example` sem valores reais.
- **Nada de regra de negócio nesta fase.** Se precisar de um exemplo para testar outbox ou RLS, use uma tabela de teste em `tests/`, não um módulo de negócio.
- **Decisões:** decisões técnicas pequenas, tome e registre no `PROGRESS.md`. Decisões que mudam um ADR aceito ou uma regra de negócio, pare e pergunte, trazendo **uma recomendação concreta** (o dono do produto costuma responder "pode seguir com a proposta"). Questões de negócio em aberto (Q-*) não são desta fase (D-024).
- **Documentação** em `docs/`, em pt-BR, frases curtas e diretas. Código, nomes de classes e mensagens de commit em inglês; mensagens de erro para o usuário em pt-BR.
- **Pronto** só com `make ci` verde. Se um gate falhar e você não conseguir resolver, diga qual, com a saída, em vez de enfraquecer o gate.

## 5. Ao terminar cada etapa

Responda com: o que foi feito, como verificar (`make ...`), o que ficou de fora e por quê, e o próximo passo. Atualize o handoff do `docs/PROGRESS.md` para que outra sessão consiga continuar só lendo esse arquivo.

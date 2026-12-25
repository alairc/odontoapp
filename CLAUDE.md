# CLAUDE.md — OdontoApp

SaaS para clínicas odontológicas, reescrito do zero a partir do legado `odontoapp/adminapp` (Laravel 7). Este arquivo vale para qualquer pessoa ou agente que abrir o projeto.

## Ritual de sessão

1. **Ler** `docs/PROGRESS.md`: fase atual, handoff (onde parou e próximo passo), decisões do dono do produto (D-*) e questões em aberto (Q-*).
2. **Ler o que a tarefa pede**: os ADRs aceitos que ela toca (`docs/adr/`), o PRD do módulo (`docs/prd/`) e o [plano de correções e testes](docs/qualidade/plano-de-correcoes-e-testes.md).
3. **Trabalhar** numa branch (`feat/…`, `fix/…`, `docs/…`), em passos pequenos, com teste antes ou junto do código.
4. **Verificar** com `make ci` verde.
5. **Atualizar** `docs/PROGRESS.md`: checklist da fase, handoff (onde parou, próximo passo concreto, o que ficou de fora e por quê) e uma linha no histórico. Outra sessão deve conseguir continuar só lendo esse arquivo.

## Mapa rápido

| Onde | O quê |
|---|---|
| `docs/PROGRESS.md` | Estado do projeto e handoff |
| `docs/adr/` | Decisões de arquitetura (ADR aceito não se edita; um novo o substitui) |
| `docs/prd/` | Regras de negócio numeradas (`RN-<AREA>-NNN`) |
| `docs/diagnostico/` | Legado, mapa de contextos, problemas conhecidos (S-*, D-*, B-*) |
| `backend/` | Laravel; módulos em `backend/src/<Modulo>/` (namespace `OdontoApp\<Modulo>`) |
| `frontend/` | Workspace npm: `app`, `site`, `packages/api-client`, `packages/ui` |
| `docker/`, `compose*.yaml`, `Makefile` | Ambiente; o Makefile é a única interface de comandos |
| `scripts/` | Scripts da CI (`check-rn-coverage.sh`, `rn-required.txt`) |

## Regras invioláveis

Adaptadas da referência (§10) aos ADRs do projeto. Onde a referência e um ADR divergem, vale o ADR.

1. **Fronteiras de módulo** (ADR-0001): um schema PostgreSQL por módulo; sem FK e sem `JOIN` entre schemas. Outro módulo só é acessado pelos `Contracts` dele (interfaces ou eventos `V1`). Módulo novo entra em `config/modules.php` e no `search_path`.
2. **Domínio puro** (ADR-0001): `Domain` é PHP puro, sem `Illuminate`, Filament nem Eloquent. VOs `final readonly`, validados no construtor. Mudança de estado só por método do agregado. `backend/app/` só tem glue.
3. **Bordas finas** (ADR-0002, ADR-0016): controller e página Filament chamam **um** caso de uso; nunca `DB`, repositório ou model. Filament só no backoffice, sem Resources Eloquent.
4. **Dados** (ADR-0001): dinheiro em centavos (`bigint`, VO `Money`), nunca `float`. Timestamps `timestamptz` em UTC, com o fuso **da clínica** aplicado pelo `Clock`. IDs UUIDv7 gerados na aplicação. Enums como `text` + `CHECK`.
5. **Tempo** (ADR-0001, ADR-0003): domínio e aplicação recebem `Clock`; nunca `now()`, `Carbon::now()`, `date()` ou `time()`. Testes usam `FrozenClock`, nunca `sleep`.
6. **Eventos** (ADR-0001): eventos saem pelo outbox na mesma transação do agregado; todo consumidor usa o `InboxGuard` e é idempotente.
7. **Erros** (ADR-0002): API responde `application/problem+json` com `code` estável em `SCREAMING_SNAKE_CASE`, todas as `violations[]` de uma vez e `correlation_id`. O domínio lança `DomainException` com `ErrorKind`; a borda traduz (`PaymentRequired` → 402).
8. **Multi-tenancy** (ADR-0004): toda tabela de conta tem `clinic_id` e a política RLS `tenant_isolation` **na mesma migration**. O `TenantContext` vem do usuário autenticado, nunca de parâmetro da requisição. Recurso de outra conta responde 404. A aplicação conecta com `odonto_app`; `odonto_system` só para classes de `config/system-jobs.php`.
9. **Autorização** (ADR-0015, T-099): todo caso de uso declara uma só destas: `#[RequiresPermission]` (chama o `Authorizer`), `#[NoPermissionRequired]` (com o motivo) ou `#[RequiresOperator]` (ação do backoffice; recebe o `OperatorGate`). Controller e front não decidem permissão.
10. **Sem admin na aplicação** (D-002, ADR-0016): nenhuma rota, guard ou flag dá acesso a outra conta. Gestão de contas só no backoffice (subdomínio próprio, IP + senha + 2FA). Operadores só por comando.
11. **Segurança** (problemas S-01 a S-05): proibido `env()` fora de `config/`; proibido `Auth::loginUsingId`/`Auth::login*` fora de `IdentityAccess`; proibido SQL bruto com valor interpolado (só bindings); proibido gravar arquivo em `public/`; nenhum segredo no código.
12. **Testes** (ADR-0003): Pest; banco sempre PostgreSQL real (`odonto_test`), **nunca SQLite**, com o papel `odonto_app`. O nome do teste começa pelo ID da regra ou da falha (`RN-AGE-010: …`, `S-02: …`). Toda falha do legado tem teste de regressão.
13. **Comandos só via Docker e `make`** (ADR-0005). Não instalar PHP, Composer, Node ou PostgreSQL no host. Todo comando novo vira alvo do Makefile.
14. **Pronto = `make ci` verde.** Gate que falha não é enfraquecido: ou se corrige, ou se reporta com a saída.

## Regras de trabalho

- **Git:** nada direto na `main`; uma branch por etapa do quadro `.worktrees/PLANO.md`, saindo da branch de integração da fase e voltando para ela por merge local (D-084). Não fazer push nem abrir PR sem pedir ao dono do produto. Mensagens de commit em inglês.
- **Versões:** última estável publicada há pelo menos 2 semanas, com tag exata (nunca `latest`, nunca `^`/`~`). Versões escolhidas ficam registradas no `PROGRESS.md`.
- **Nenhum dado real:** do legado (`~/Documentos/projetos/odontoapp/adminapp`) só se lê código-fonte. Nunca abrir `public/files/`, `storage/` ou `.env` do legado (há dados de pacientes). Dados de exemplo são sempre fictícios.
- **Segredos:** `.env` fora do git; `.env.example` sem valores reais.
- **Regra de negócio** só no módulo dono e só com RN decidida. RN "Em aberto" não é implementada; as questões do PRD (Q-*) são levadas ao dono do produto, com proposta, antes de começar o módulo (D-024).
- **Decisões:** decisão técnica pequena se toma e se registra no `PROGRESS.md`. Decisão que muda ADR aceito ou regra de negócio: parar e perguntar, trazendo **uma recomendação concreta**.
- **Idioma:** documentação em `docs/`, em pt-BR, frases curtas e diretas. Código, nomes de classes e commits em inglês. Mensagens de erro para o usuário em pt-BR.
- **Ao terminar uma tarefa**, responder com: o que foi feito, como verificar (`make …`), o que ficou de fora e por quê, e o próximo passo.

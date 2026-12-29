# OdontoApp — the only command interface (ADR-0005).
# Nothing runs on the host besides Docker, Docker Compose and make.
# `make help` lists the targets.

SHELL := /bin/bash
.DEFAULT_GOAL := help

export UID := $(shell id -u)
export GID := $(shell id -g)

# CI=1 (set by GitHub Actions) switches to the "ci" image without bind mounts.
COMPOSE_FILES := -f compose.yaml
ifdef CI
COMPOSE_FILES += -f compose.ci.yaml
endif

DC      := docker compose $(COMPOSE_FILES)
RUN     := $(DC) run --rm -T app
EXEC    := $(DC) exec app
ARTISAN := $(RUN) php artisan
# 1G as in coverage: the architecture suite parses the whole src/ and outgrows the 256M of the image.
PEST    := $(RUN) php -d memory_limit=1G vendor/bin/pest
# Processes of the parallel mutation run, one test database each (D-089).
MUTATE_PROCESSES ?= 8
# The group mutates() gives its tests: the same tests judge the mutants in every target.
MUTATE  := $(RUN) php tools/mutate.php $(MUTATE_PROCESSES) --group=__pest_mutate_only
# --build: in CI the image carries the code, so it must be rebuilt before each use.
FRONT   := $(DC) run --rm -T --build frontend
E2E     := $(DC) --profile e2e

# Targets that belong to a later step fail loudly instead of pretending to work.
define pending
	@echo "make $@: ainda não disponível ($(1)). Ver docs/PROGRESS.md." >&2; exit 1
endef

.PHONY: help
help: ## Lista os alvos
	@grep -hE '^[a-zA-Z0-9_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "} {printf "  \033[36m%-30s\033[0m %s\n", $$1, $$2}'

##@ Ambiente
.PHONY: setup up down logs sh psql redis-cli build composer
setup: ## Cria o .env, constrói as imagens, instala dependências e sobe o ambiente
	./scripts/setup-env.sh
	$(DC) build
	$(RUN) composer install --no-interaction --no-progress
	$(MAKE) up
	$(MAKE) migrate

build: ## Reconstrói as imagens
	$(DC) build

up: ## Sobe todos os serviços, espera ficarem saudáveis e prepara os buckets do Garage
	$(DC) up -d --wait
	DC="$(DC)" ./scripts/garage-init.sh

down: ## Para os serviços
	$(DC) down

logs: ## Acompanha os logs (s=<serviço> para um só)
	$(DC) logs -f $(s)

sh: ## Shell no container da aplicação
	$(EXEC) sh

composer: ## Roda o Composer (c="require x/y:1.2.3")
	$(RUN) composer $(c)

psql: ## psql no banco principal, como odonto_migrator
	$(DC) exec postgres sh -c 'PGPASSWORD="$$ODONTO_MIGRATOR_PASSWORD" psql -h 127.0.0.1 -U odonto_migrator -d "$$ODONTO_DB_DATABASE"'

redis-cli: ## redis-cli no Redis
	$(DC) exec redis redis-cli

##@ Banco
.PHONY: migrate fresh seed-demo
migrate: ## Roda as migrations (papel odonto_migrator)
	$(ARTISAN) migrate --database=pgsql_migrator --force

fresh: ## Recria o banco local do zero
	$(ARTISAN) migrate:fresh --database=pgsql_migrator --force

seed-demo: ## Dados fictícios de demonstração (nunca dados do legado)
	$(call pending,primeiro módulo de negócio)

##@ Qualidade
.PHONY: test test-unit test-integration test-feature test-contract test-arch test-concurrency coverage test-databases mutate mutate-changed mutate-quick lint format stan qa rn-coverage images-check
test: ## Todas as suítes de testes; f="tests/… --filter=…" roda só uma parte
	$(PEST) $(f)

test-unit: ## Suíte Unit
	$(PEST) --testsuite=Unit

test-integration: ## Suíte Integration (PostgreSQL real)
	$(PEST) --testsuite=Integration

test-feature: ## Suíte Feature (PostgreSQL real)
	$(PEST) --testsuite=Feature

test-contract: ## Suíte Contract
	$(PEST) --testsuite=Contract

test-arch: ## Suíte Architecture
	$(PEST) --testsuite=Architecture

test-concurrency: ## Suíte Concurrency (PostgreSQL real, duas conexões)
	$(PEST) --testsuite=Concurrency

# Same container for both commands: the Clover report does not survive `run --rm`.
# 2G: the whole suite runs in one process and pcov keeps its data (T-098);
# 1G stopped being enough to write the report past 2,000 tests (T-294).
coverage: ## Todas as suítes com cobertura: global >= 80%, Domain + Application >= 90%
	$(RUN) sh -c 'php -d memory_limit=2G vendor/bin/pest --coverage --coverage-clover=build/coverage/clover.xml && php tools/coverage-gate.php build/coverage/clover.xml 80 90'

test-databases: ## Cria e migra os bancos odonto_test_1..N da mutação em paralelo (N = MUTATE_PROCESSES)
	DC="$(DC)" ./scripts/test-databases.sh $(MUTATE_PROCESSES)

mutate: test-databases ## Mutation testing nas classes críticas (covers()/mutates()), em paralelo, score >= 80%
	$(MUTATE) --min=80

mutate-changed: ## Mutation só das classes alteradas desde o último make ci verde (pelo git), score >= 80%
	@changed=$$(./scripts/ci-green.sh changed) || exit 1; \
	classes=$$(printf '%s\n' "$$changed" | $(RUN) php tools/mutate-classes.php) || exit 1; \
	if [ -z "$$classes" ]; then echo "mutate-changed: nenhuma classe crítica mudou."; exit 0; fi; \
	echo "mutate-changed: $$classes" | tr ',' '\n'; \
	$(MAKE) test-databases && $(MUTATE) --min=80 --ignore-min-score-on-zero-mutations --class="$$classes"

# Pest takes a single path in parallel: one file or directory runs in parallel, a list in sequence.
mutate-quick: ## Mutation só das classes que os testes dados declaram (mutates()); f="tests/…" (uma pasta roda em paralelo; vários caminhos, em sequência); mostra o que sobreviveu, sem nota mínima
	@test -n "$(f)" || { echo 'Informe os testes: make mutate-quick f="tests/…"'; exit 2; }
ifeq ($(word 2,$(f)),)
	$(MAKE) test-databases
	$(MUTATE) $(f)
else
	$(PEST) --mutate $(f)
endif

lint: ## Pint em modo verificação (não altera arquivos)
	$(RUN) vendor/bin/pint --test

format: ## Pint corrigindo o estilo
	$(RUN) vendor/bin/pint

stan: ## Larastan nível 8, sem baseline
	$(RUN) vendor/bin/phpstan analyse --no-progress --memory-limit=1G

qa: lint stan test ## lint + stan + testes

rn-coverage: ## Toda RN de scripts/rn-required.txt tem teste
	$(DC) run --rm -T -v ./scripts:/opt/scripts:ro app sh /opt/scripts/check-rn-coverage.sh --strict /opt/scripts/rn-required.txt tests

images-check: ## Nenhuma imagem do Compose sem tag ou com tag latest
	@bad=$$($(DC) config --images | grep -vE ':[^/]+$$' ; $(DC) config --images | grep -E ':latest$$'); \
	if [ -n "$$bad" ]; then echo "Imagens sem tag fixa:" >&2; echo "$$bad" >&2; exit 1; fi; \
	echo "images-check: todas as imagens com tag fixa."

##@ Front-end
.PHONY: npm front-install front-dev front-test front-vitest front-build e2e
npm: ## Roda o npm no workspace do front (c="install -w @odontoapp/app pacote@1.2.3")
	$(FRONT) npm $(c)

front-install: ## npm ci no workspace
	$(FRONT) npm ci

front-dev: ## Servidores do Vite: app em :5173 e site em :5174 (API pelo nginx)
	$(MAKE) up
	$(DC) --profile frontend up -d frontend frontend-site

front-test: ## ESLint, tsc e Vitest
	$(FRONT) npm run check

front-vitest: ## Só o Vitest de uma parte do front; f="app/src/routes/X.test.tsx …"
	@test -n "$(f)" || { echo 'Informe os testes: make front-vitest f="app/src/…"'; exit 2; }
	$(FRONT) npx vitest run $(f)

front-build: ## vite build dos dois pacotes
	$(FRONT) npm run build

e2e: ## Playwright contra a imagem de produção do front (estáticos + CSP + proxy)
	$(E2E) build web e2e
	$(E2E) up -d --wait web
	$(E2E) run --rm -T e2e; status=$$?; $(E2E) rm -sf web >/dev/null; exit $$status

##@ Contrato
.PHONY: openapi
openapi: ## Gera o OpenAPI e compara com o versionado
	$(call pending,primeiro endpoint da API)

##@ CI
# Same gates locally and on GitHub Actions (CI=1 uses compose.ci.yaml); only the mutation
# changes (ADR-0019). `coverage` runs every suite (it replaces `test`) and applies the
# coverage gate; mutation runs on the classes marked with mutates() (ADR-0003).
# `ci` and `ci-full` move refs/ci/last-green when they end green (scripts/ci-green.sh);
# `ci-tests` does not, because it leaves the mutation for the next `ci`.
.PHONY: ci ci-tests ci-full
ci: CI_MUTATE := mutate-changed
ci: ## Tudo o que uma fase ou PR precisa: todos os testes e a mutação do que mudou desde o último verde
ci-tests: CI_MUTATE :=
ci-tests: ## O make ci sem mutação; é o que o GitHub roda
ci-full: CI_MUTATE := mutate
ci-full: ## O make ci com a mutação do sistema inteiro (horas); só quando o dono do produto pedir
ci ci-tests ci-full:
	@if [ "$(CI_MUTATE)" = mutate-changed ]; then ./scripts/ci-green.sh changed >/dev/null; fi
	./scripts/ci-green.sh start
	./scripts/setup-env.sh
	$(MAKE) images-check
	$(DC) build
	$(MAKE) up
	$(MAKE) migrate
	$(MAKE) lint
	$(MAKE) stan
	$(MAKE) rn-coverage
ifndef CI
	$(MAKE) front-install
endif
	$(MAKE) front-test
	$(MAKE) front-build
	$(MAKE) coverage
	$(if $(CI_MUTATE),$(MAKE) $(CI_MUTATE))
	$(MAKE) e2e
	$(if $(CI_MUTATE),./scripts/ci-green.sh record)

##@ Backoffice e operação (só por comando: ADR-0016, RN-BKO-008/014/035)
.PHONY: backoffice-operator backoffice-operator-reset-2fa account-legal-extract
backoffice-operator: ## Operador do backoffice: c="create --email=… --name=…", c="deactivate --email=… --reason=…" ou c="reset-password --email=… --reason=…"
	$(ARTISAN) backoffice:operator $(c)

backoffice-operator-reset-2fa: ## Redefine o 2FA de um operador: c="--email=… --reason=…"
	$(ARTISAN) backoffice:operator-reset-2fa $(c)

account-legal-extract: ## Extração legal de conta encerrada (exige motivo)
	$(call pending,módulo Backoffice — RN-BKO-035)

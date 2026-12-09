# ADR-0005 — Docker em todos os ambientes e Makefile como interface única

- **Status:** Aceito
- **Data:** 2026-12-09
- **RNs relacionadas:** RN-BKO-008, RN-BKO-014, RN-BKO-035

## Contexto

O legado roda em PHP 7.2 instalado na máquina, com dependências diferentes entre desenvolvimento e produção e segredos no código (S-05). A referência usa Docker em todos os ambientes e um Makefile como única forma de rodar comandos, com `make ci` reproduzindo localmente o que a CI roda.

Alguns procedimentos do produto **só podem** ser feitos por comando no servidor: criar operador do backoffice (RN-BKO-008), redefinir o 2FA (RN-BKO-014) e extrair dados de conta encerrada por requisição legal (RN-BKO-035).

## Decisão

1. **Nada roda no host** além de Docker, Docker Compose e `make`. PHP, Composer, Node, PostgreSQL e Redis ficam em containers.
2. **Backend: um Dockerfile multi-stage** — `base` → `dev` (Composer, pcov, Xdebug desligado por padrão, UID/GID do host) → `ci` (código copiado, sem bind mount) → `prod` (`--no-dev`, OPcache sem `validate_timestamps`, caches de config/rota/evento no entrypoint). **Uma imagem, vários papéis:** a mesma imagem roda `app` (PHP-FPM), `horizon` e `scheduler`, mudando só o comando.
3. **Front-end: Dockerfile próprio** com `dev` (servidor do Vite) e `prod` (só os arquivos estáticos do build, servidos pelo Caddy/nginx — ADR-0006).
4. **`compose.yaml` local:**

   | Serviço | Papel |
   |---|---|
   | `nginx` | Proxy HTTP → `app:9000`; em dev, também serve `app.localhost`, `www.localhost` e `backoffice.localhost` |
   | `app` | PHP-FPM (API e backoffice) |
   | `horizon` | Filas (`events`, `notifications`, `default`) |
   | `scheduler` | `schedule:work` (outbox relay, faturas, inadimplência, expiração de links, anonimização) |
   | `postgres` | PostgreSQL com extensões, schemas, papéis (ADR-0004) e banco `odonto_test`, criados no init |
   | `redis` | Filas, cache, locks |
   | `mailpit` | Captura de e-mails |
   | `frontend` | Servidor do Vite (profile `frontend`) |
   | `e2e` | Playwright (profile `e2e`) |

   Serviços de ADRs futuros entram aqui quando aceitos (armazenamento S3-compatível do ADR-0007, renderizador de PDF do ADR-0008). `compose.ci.yaml` sobrescreve para a CI (imagem `ci`, sem volumes).
5. **Versões fixadas** com tag exata (nunca `latest`), última estável no início do projeto e publicada há pelo menos 2 semanas. Ponto de partida, a confirmar na criação do repositório: PHP 8.5 FPM, PostgreSQL 19, Redis 8, Node 26 (Alpine).
6. **Makefile como interface única:**

   | Grupo | Alvos |
   |---|---|
   | Ambiente | `setup`, `up`, `down`, `logs`, `sh`, `psql`, `redis-cli` |
   | Banco | `migrate`, `fresh`, `seed-demo` (dados fictícios, nunca dados reais do legado) |
   | Qualidade | `test`, `test-unit`, `test-integration`, `test-feature`, `test-arch`, `test-concurrency`, `mutate`, `lint`, `stan`, `qa`, `rn-coverage` |
   | Front | `front-install`, `front-dev`, `front-test`, `front-build`, `e2e` |
   | Contrato | `openapi` (gera e compara o OpenAPI) |
   | CI | `ci` (tudo o que a CI roda, na mesma ordem) |
   | Backoffice | `backoffice-operator` (criar, desativar, redefinir senha), `backoffice-operator-reset-2fa` |
   | Operação | `account-legal-extract` (RN-BKO-035, exige motivo e grava auditoria) |

7. **Segredos** só em `.env` (fora do git; `.env.example` sem valores reais) e no cofre em produção. Chaves com papéis separados: `APP_KEY`, chave do segredo TOTP do backoffice, chave de criptografia dos pacotes de exportação, senhas por papel de banco.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Laravel Sail | Pensado para desenvolvimento; não cobre a imagem de produção nem a de CI a partir do mesmo Dockerfile |
| Ambiente instalado no host | Diferença entre máquinas e produção; é parte do problema do legado |
| Scripts soltos (`bin/*.sh`) ou `composer scripts` | Sem um ponto único, cada pessoa roda de um jeito; o Makefile documenta e padroniza |
| Imagens separadas para API, worker e scheduler | Risco de worker e API rodarem código diferente; uma imagem com vários comandos evita isso |

## Consequências

- **Positivas:** ambiente idêntico em dev, CI e produção; `make ci` local antecipa a falha da CI; os procedimentos sensíveis (operador, 2FA, extração legal) existem só como comando, nunca como rota.
- **Negativas / custos:** Docker exige recursos da máquina de desenvolvimento; I/O de bind mount pode ser lento fora do Linux; a imagem `ci` precisa ser reconstruída quando dependências mudam.
- **Passa a ser obrigatório:** todo comando novo vira alvo do Makefile; nenhuma documentação manda rodar `php`/`composer`/`npm` direto no host.

## Conformidade

- CI roda `make ci` com `compose.ci.yaml`; não há passo da CI fora do Makefile.
- Architecture (S-05): proibido `env()` fora de `config/`; proibidos literais com aparência de segredo no código.
- CI: `docker compose config` valida que nenhuma imagem usa tag `latest`.
- Feature: não existe rota HTTP para criar operador, redefinir 2FA ou extrair dados de conta encerrada (RN-BKO-008, RN-BKO-014, RN-BKO-035).

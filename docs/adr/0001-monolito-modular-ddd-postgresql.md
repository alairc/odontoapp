# ADR-0001 — Monólito modular com DDD e PostgreSQL

- **Status:** Aceito
- **Data:** 2026-12-09
- **RNs relacionadas:** RN-GER-001 a RN-GER-010, RN-IAM-001

## Contexto

O legado (`adminapp`, Laravel 7, MySQL) concentra regra de negócio em controllers e views, lê tabelas de qualquer assunto por `JOIN` e não tem fronteiras: o plano de tratamento apaga e recria parcelas (D-01), relatórios cruzam tudo com tudo e um defeito em um assunto vaza para outro. O [inventário](../diagnostico/inventario-legado.md) e os [problemas conhecidos](../diagnostico/problemas-conhecidos.md) mostram que a maior parte das falhas nasce dessa falta de fronteira.

O produto é um SaaS para várias clínicas, mantido por uma equipe pequena. Não há volume que justifique serviços separados, mas há assuntos bem distintos (agenda, prontuário, financeiro, assinatura) com regras próprias.

A decisão foi **escrever um projeto novo** (`odontoapp_refact`), e não estrangular o legado por dentro: o legado é antigo demais (PHP 7.2, Laravel 7) para receber a nova estrutura ao lado. Os dados vêm depois por ETL (ADR-0009).

## Decisão

1. **Uma aplicação Laravel, um deploy, um banco PostgreSQL**, dividida em módulos que são os bounded contexts do [mapa de contextos](../diagnostico/mapa-de-contextos.md). Laravel é só infraestrutura (HTTP, container, filas, migrations).
2. **Módulos e schemas:**

   | Módulo | Schema | PRD |
   |---|---|---|
   | `IdentityAccess` | `identity` | PRD-001 |
   | `Clinics` | `clinics` | PRD-001 |
   | `Subscriptions` | `subscriptions` | PRD-009 |
   | `Patients` | `patients` | PRD-002 |
   | `Scheduling` | `scheduling` | PRD-003 |
   | `ClinicalRecords` | `clinical` | PRD-004 |
   | `Catalog` | `catalog` | PRD-005 |
   | `TreatmentPlans` | `treatment` | PRD-006 |
   | `Receivables` | `receivables` | PRD-006 |
   | `Reporting` | `reporting` | PRD-007 |
   | `Notifications` | `notifications` | futuro |
   | `Backoffice` | `backoffice` | PRD-008 (operadores, 2FA, auditoria do backoffice — ADR-0016) |

   O schema `shared` guarda só o técnico e transversal: outbox, inbox, auditoria, registros de acesso e dados de referência (UFs, municípios, feriados nacionais).
3. **Código em `backend/src/<Modulo>/`**, namespace `OdontoApp\<Modulo>\…`, com as camadas da referência:

   | Camada | Conteúdo | Pode depender de |
   |---|---|---|
   | `Domain` | Agregados, VOs, enums com transições, eventos de domínio, políticas, exceções, interfaces de repositório. PHP puro | `Shared\Domain` |
   | `Application` | Casos de uso, consultas, DTOs, portas de saída, reações a eventos, projeções | `Domain`, `Shared\Application`, `Contracts` de outros módulos |
   | `Infrastructure` | Repositórios PostgreSQL (Query Builder), adapters, migrations, ServiceProvider | Tudo do próprio módulo, Laravel |
   | `Interfaces` | HTTP `/api/v1`, páginas Filament (só no backoffice), comandos de console, listeners | `Application` do próprio módulo |
   | `Contracts` | Única superfície visível a outros módulos: interfaces de consulta/comando com DTOs e eventos de integração `V1` | Nada de fora |

   `backend/app/` fica só com glue (providers, health check).
4. **Banco:** FK só dentro do mesmo schema; entre módulos, referência por ID, **sem FK e sem `JOIN`**. Migrations dentro do módulo. Convenções:
   - IDs UUIDv7 gerados na aplicação;
   - dinheiro em centavos (`bigint`) com o VO `Money`, nunca `float` (corrige D-04);
   - `timestamptz` em UTC, com o fuso **da clínica** aplicado pelo `Clock` e na apresentação (agenda, "hoje", atrasos);
   - enums como `text` + `CHECK`;
   - `citext` para e-mail (RN-IAM-011);
   - extensões `pg_trgm`, `unaccent`, `citext` (busca de paciente sem acento, RN-PAC);
   - migrations em expand/contract.
5. **Comunicação entre módulos:** assíncrona por **evento de integração V1 → outbox transacional → fila → consumidor idempotente** (inbox) como padrão; síncrona por interface em `Contracts` só quando a regra exige consistência imediata (ex.: `IdentityAccess` respondendo permissões a cada requisição, RN-IAM-027; `Catalog` fornecendo o snapshot de procedimento ao montar o plano). Leituras cruzadas do legado viram **projeções locais** (mapa de contextos §3). Projeção ausente → a regra nega (falha fechada).
6. **Shared kernel** só com primitivos: `Money`, `Uuid`, `Clock` (com fuso da clínica), `Cpf`, `Cnpj`, `Cep`, `Phone`, `Email`, `PersonName`, `AggregateRoot` (eventos + versão para lock otimista), `DomainEvent`, `DomainException` + `ErrorKind`, `TransactionManager`, `EventPublisher`, outbox/inbox, `TenantContext` (ADR-0004), `AuditTrail`. Nenhuma regra de negócio de contexto entra no Shared.
7. **Táticas de DDD obrigatórias:** mudança de estado só por método do agregado; VOs `final readonly` validados no construtor; máquinas de estado em enums (ex.: status do agendamento, RN-AGE-030; situação da assinatura, PRD-009); especificações que devolvem **todas** as violações; o domínio nunca chama `now()`.
8. **Lista de módulos em `config/modules.php`**: é dela que saem os testes de arquitetura, o carregamento de providers, rotas, migrations e páginas do backoffice. Módulo novo entra na lista e já fica coberto pelas regras.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Laravel "tradicional" (`app/Models`, controllers com regra) | É o que o legado é; reproduz as falhas de fronteira que estamos corrigindo |
| Microsserviços | Custo de operação (deploy, rede, consistência distribuída) desproporcional para a equipe e o volume; o monólito modular permite extrair um módulo depois, trocando só o transporte |
| Um schema único com prefixo de tabela por módulo | Fronteira só por convenção; schema por módulo deixa o teste de migrations e os `GRANT` por papel de banco (ADR-0004, ADR-0016) simples de verificar |
| Estrangular o legado por dentro (Strangler Fig) | Exige subir o legado de Laravel 7 / PHP 7.2 até a versão atual antes de começar; reescrever é mais barato, e o ETL (ADR-0009) cobre a continuidade dos dados |
| Eloquent nos repositórios | Acopla o domínio ao ActiveRecord; Query Builder com hidratação manual mantém o agregado puro. Eloquent fica restrito a onde o framework pede (autenticação), com sufixo `Model`, dentro de `Infrastructure` |
| MySQL (como o legado) | Sem RLS nem schemas no mesmo sentido; PostgreSQL dá RLS (ADR-0004), `citext`, `unaccent`, `pg_trgm` e `SKIP LOCKED` para o outbox |

## Consequências

- **Positivas:** cada regra tem um dono claro; fronteiras verificadas por teste; módulos testáveis sem banco (Unit com repositórios in-memory); a separação `TreatmentPlans` × `Receivables` torna impossível repetir o D-01 (parcelas recriadas).
- **Negativas / custos:** mais arquivos e cerimônia por funcionalidade; projeções precisam ser mantidas por eventos; relatórios (PRD-007) dependem de read models em `reporting` em vez de `JOIN` direto; consistência eventual entre módulos (a agenda pode ver o nome novo do paciente alguns segundos depois).
- **Passa a ser obrigatório:** todo módulo novo entra em `config/modules.php` e no `search_path`; todo evento cruzado é V1 em `Contracts/Events/V1`; mudança incompatível de evento cria V2; todo consumidor usa o `InboxGuard`.

## Conformidade

- `tests/Architecture/LayersTest.php`: testes `arch()` gerados de `config/modules.php` — `Domain` não usa `Illuminate`, Filament nem as outras camadas; `Application` não usa `Infrastructure`/`Interfaces`; `Interfaces` não usa `DB` nem `Infrastructure\Persistence`; um módulo só usa `Contracts` dos outros; `src` não usa `App`.
- `tests/Architecture/MigrationBoundariesTest.php`: nenhuma migration cria FK para outro schema; nenhuma consulta em `Infrastructure` referencia tabela de outro schema.
- `tests/Architecture/DomainPurityTest.php`: VOs são `final readonly`; proibido `now()`, `Carbon::now()`, `date()` e `time()` em `Domain`/`Application`; proibido `float` em propriedades de dinheiro.
- Integration: consumidor de evento recebendo o mesmo evento 2× produz o mesmo estado.

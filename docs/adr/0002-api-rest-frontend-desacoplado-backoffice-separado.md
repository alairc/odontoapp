# ADR-0002 — API REST `/api/v1`, front React desacoplado e backoffice separado

- **Status:** Aceito
- **Data:** 2026-12-09
- **RNs relacionadas:** RN-GER-*, RN-IAM-005, RN-IAM-006, RN-IAM-020, RN-ASS-062, RN-BKO-001

## Contexto

No legado, telas Blade/jQuery misturam regra, consulta e HTML; validação de negócio fica no navegador (bloqueios de agenda só visuais, B-02), há um usuário "admin" dentro da aplicação (S-11) e respostas de erro sem padrão. Os PRDs exigem que toda regra seja aplicada no servidor (RN-IAM-020), que a gestão das contas saia da plataforma (D-002) e que o front mostre **todas** as violações de uma vez.

São quatro públicos, com exigências de segurança diferentes:

| Público | O que usa |
|---|---|
| Usuários da clínica | Aplicação (agenda, prontuário, financeiro…) |
| Visitante / futuro cliente | Site com planos e cadastro (PRD-009) |
| Paciente | Link de anamnese online (RN-PRO-016) |
| Operador da plataforma | Backoffice (PRD-008) |

## Decisão

1. **Endereços** (o domínio é definido no ADR-0014):

   | Endereço | Serve | Sessão |
   |---|---|---|
   | `app.<dominio>` | SPA da aplicação (ADR-0006) + `/api/v1` + `/sanctum/csrf-cookie` na **mesma origem** | Cookie Sanctum da aplicação |
   | `www.<dominio>` | Site de planos e cadastro (ADR-0006) + `/api/v1/public/*` na mesma origem | Nenhuma |
   | `backoffice.<dominio>` | Painel Filament (ADR-0016) | Cookie próprio, guard `backoffice` |

   O link de anamnese e a aceitação de convite são rotas públicas da SPA (`app.<dominio>/anamnese/{token}`, `/convite/{token}`), chamando endpoints públicos com token.
2. **API REST `/api/v1`**, única porta de entrada da aplicação e do site:
   - controller fino: Form Request valida a **forma**, monta a entrada, chama **um** caso de uso e transforma a saída em Resource. Regra de negócio fica no domínio;
   - JSON em `snake_case`, envelope `{ data, meta, links }`, dinheiro `{ "amount": 15000, "currency": "BRL" }`, datas ISO-8601 em UTC (com o fuso da clínica em `meta` para exibição), IDs UUID como string;
   - paginação por cursor nas listagens;
   - concorrência otimista em `PATCH` (versão esperada) → 409;
   - `Idempotency-Key` em operações que não podem duplicar (registrar pagamento, aprovar plano, enviar anamnese pelo link);
   - `X-Correlation-Id` em logs, jobs e outbox;
   - OpenAPI gerado do código (Scramble), versionado no repositório; o front gera os tipos dele (ADR-0006).
3. **Erros em `application/problem+json` (RFC 9457)** com `code` estável em `SCREAMING_SNAKE_CASE`, `reasons[]`, `violations[]` (todas de uma vez) e `correlation_id`. O domínio lança `DomainException` com `ErrorKind`; a borda traduz:

   | `ErrorKind` | HTTP | Exemplo |
   |---|---|---|
   | `BusinessRule` | 422 | `APPOINTMENT_CONFLICT`, `TOOTH_INVALID` |
   | `NotAllowed` | 403 | `FORBIDDEN` com a permissão que falta (RN-IAM-020) |
   | `NotFound` | 404 | recurso de outra conta também responde 404 (RN-IAM-001) |
   | `Conflict` | 409 | versão desatualizada, duplicidade, idempotência |
   | `PaymentRequired` | 402 | `ACCOUNT_DELINQUENT` (RN-ASS-062) |
   | `Unavailable` | 503 | dependência externa fora |

   Não autenticado é 401 (framework). Mensagens em pt-BR; o front traduz a partir do `code`, nunca do texto.
4. **Situação da conta aplicada na borda:** um middleware lê a situação da conta (projeção de `Subscriptions` em `IdentityAccess`) e, para conta inadimplente, só deixa passar as rotas da tela de inadimplência e de sessão (402 nas demais); conta pendente, recusada, suspensa ou encerrada não autentica (RN-IAM-005).
5. **Nenhum "admin" dentro da aplicação** (D-002): não existe rota, guard, tipo de usuário ou flag que dê acesso a outra conta. O **backoffice** é outro endereço, outro guard e outra tabela de usuários (ADR-0016). Filament é usado **só** no backoffice, com páginas finas que chamam casos de uso (sem Resources Eloquent).

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Blade/Livewire na aplicação | Mistura tela e regra como o legado; o front desacoplado com cliente tipado faz a mudança de contrato quebrar o build em vez de quebrar em produção |
| GraphQL | Custo de autorização por campo e de cache maior; as telas são CRUD e consultas previsíveis, bem servidas por REST |
| Admin dentro da aplicação com papel "superusuário" | Proibido pela D-002; é a origem do S-11 |
| Backoffice no mesmo endereço (`/admin`), como na referência | Impede o bloqueio por IP na borda sem afetar a aplicação e expõe a existência do painel; subdomínio próprio permite 404 para IP não autorizado (RN-BKO-002) |
| API em subdomínio próprio (`api.<dominio>`) com CORS | Exige CORS e cookie entre origens; a mesma origem elimina as duas coisas |

## Consequências

- **Positivas:** toda regra testável por Feature test na API; o front não consegue "esquecer" uma validação, porque ela está no servidor; o backoffice pode ser fechado por IP sem tocar na aplicação.
- **Negativas / custos:** três endereços para configurar (TLS, DNS, Caddy); o site e a aplicação são builds separados (ADR-0006); manter o OpenAPI atualizado é parte do `make ci`.
- **Passa a ser obrigatório:** todo endpoint tem teste do caminho feliz e do `problem+json` de cada erro; todo `code` novo entra no catálogo de erros (`docs/api/erros.md`, criado na fase 1).

## Conformidade

- Architecture: controllers e páginas Filament não usam `DB`, `Infrastructure\Persistence` nem models; Filament só existe em `Interfaces\Filament` e só é registrado no painel do backoffice.
- Feature: teste genérico percorre todas as rotas da API e verifica que erros saem em `problem+json` com `code` e `correlation_id`.
- Feature: com conta inadimplente, toda rota fora da lista permitida responde 402 `ACCOUNT_DELINQUENT` (gerado a partir da tabela de rotas).
- CI: `make openapi` gera o documento e falha se ele diferir do versionado; o typecheck do front usa esse documento.

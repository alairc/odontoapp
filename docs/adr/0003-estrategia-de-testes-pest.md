# ADR-0003 — Estratégia de testes com Pest

- **Status:** Aceito
- **Data:** 2026-12-09
- **RNs relacionadas:** RN-GER-010 (D-001); todas as RNs dos PRDs

## Contexto

O legado não tem testes. A D-001 exige que **toda** falha encontrada (S-01 a S-11, D-01 a D-08, B-01 a B-13) seja corrigida na nova versão **com teste Pest**. O [plano de correções e testes](../qualidade/plano-de-correcoes-e-testes.md) já liga cada falha a uma RN e a um teste nomeado.

Algumas regras só se provam com banco real (RLS, `FOR UPDATE`, índices únicos, concorrência na agenda) e outras dependem do tempo (carência de 10 dias, teste de 60 dias, janela de 24 h da evolução, guarda de 20 anos).

## Decisão

1. **Pest** em todas as suítes do backend:

   | Suíte | Cobre | Dependências |
   |---|---|---|
   | **Unit** | Domínio e casos de uso, com repositórios in-memory e fakes de portas (`FrozenClock`, `ManualBillingGateway` fake, `FakeFileStorage`) | Nenhuma |
   | **Integration** | Repositórios, RLS, outbox/inbox, projeções, locks, migrations, ETL | PostgreSQL real |
   | **Feature** | Endpoints ponta a ponta, autorização, `problem+json`, situação da conta, páginas e ações do backoffice | PostgreSQL real, portas fake |
   | **Contract** | Adapters externos com fixtures gravadas, sem rede | Nenhuma |
   | **Architecture** | Camadas, fronteiras, migrations, pureza do domínio, regras de segurança (S-01, S-03, S-04, S-05) | Nenhuma |
   | **Concurrency** | Disputa real pelo mesmo horário da agenda (CA-AGE-003), aprovação dupla de plano, pagamento duplo | PostgreSQL real, duas conexões |

2. **SQLite é proibido.** Integration, Feature e Concurrency rodam num banco `odonto_test` com as mesmas extensões, schemas, papéis de banco e políticas RLS de produção (ADR-0004). Os testes rodam com o papel `odonto_app`, nunca com o dono das tabelas, para que a RLS valha.
3. **Rastreabilidade:** o nome do teste começa pelo ID da regra (`RN-AGE-010: …`) ou da falha corrigida (`S-02: …`). O script `scripts/check-rn-coverage.sh --strict` falha a CI se uma RN de `scripts/rn-required.txt` não tiver teste; a lista cresce a cada módulo entregue. RN "Em aberto" não entra na lista até ser decidida (D-024).
4. **Tempo sempre pelo `Clock`:** testes de prazo usam `FrozenClock` e avançam o relógio; nenhum teste usa `sleep` nem depende da hora da máquina. O fuso da clínica faz parte dos datasets (ex.: virada do dia em `America/Manaus` × `America/Sao_Paulo`).
5. **Regras de escrita:**
   - repositórios in-memory em vez de mocks de repositório;
   - Test Data Builders de domínio no Unit; factories só em Integration/Feature;
   - datasets do Pest para tabelas de regras (CPF/CNPJ, transições de status, dentes FDI, limites de plano);
   - todo caso de uso tem teste do caminho feliz e de cada exceção de domínio;
   - todo endpoint tem teste de `problem+json`, de 401, de 403 por permissão (ADR-0015) e de 404 para recurso de outra conta (ADR-0004);
   - Feature verifica que o evento foi gravado no outbox; Integration verifica que o consumidor é idempotente.
6. **Front-end** (ADR-0006): Vitest + Testing Library para componentes e regras de tela; Playwright para E2E dos fluxos críticos (login, agendar, registrar evolução, cadastro pelo site, tela de inadimplência, link de anamnese).
7. **Gates da CI** (`make ci`, igual local e remoto):

   | Gate | Critério |
   |---|---|
   | Testes | 100% verdes em todas as suítes |
   | Cobertura | `Domain` + `Application` ≥ 90%; global ≥ 80% |
   | Mutation | `--mutate` em classes críticas (agenda, parcelas, assinatura, autorização), score ≥ 80% |
   | Estática | Larastan nível 8, sem baseline (projeto novo) |
   | Estilo | `pint --test` |
   | Arquitetura | Todos os `arch()` verdes |
   | RN | Nenhuma RN obrigatória sem teste |
   | Front | ESLint, `tsc --noEmit`, Vitest, `vite build`, Playwright |

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| PHPUnit puro | Pest roda sobre o PHPUnit e acrescenta `arch()`, datasets e mutation com menos código; a referência já usa Pest |
| SQLite em memória nos testes | Não tem RLS, schemas, `citext`, `SKIP LOCKED` nem o mesmo comportamento de locks; testaria um banco que não vai para produção |
| Testes de caracterização do legado (como sugere a referência §11.3) | Fazem sentido ao estrangular um legado; aqui o projeto é novo, e o comportamento correto já está nas RNs. As falhas do legado viram **testes de regressão** nomeados pela falha |
| Mocks de repositório | Testam a implementação, não o comportamento; quebram a cada refatoração |
| Cobertura sem gate | Sem gate, a cobertura cai; o gate por camada concentra a exigência onde está a regra |

## Consequências

- **Positivas:** toda falha do legado tem um teste que impede a volta; mudança de regra mostra quais RNs foram afetadas; prazos longos (20 anos, 60 dias) testados em milissegundos.
- **Negativas / custos:** Integration e Feature exigem PostgreSQL no Docker (mais lento que SQLite); mutation testing é caro e roda só nas classes críticas; manter `rn-required.txt` é trabalho a cada módulo.
- **Passa a ser obrigatório:** nada é pronto sem `make ci` verde; toda RN nova ganha teste citando o ID.

## Conformidade

- `make ci` executa todos os gates acima; a CI do GitHub roda o mesmo alvo.
- `scripts/check-rn-coverage.sh --strict` no `make ci`.
- Architecture: `tests/` não usa `RefreshDatabase` com SQLite; `phpunit.xml` aponta para PostgreSQL; nenhum teste usa `sleep()`.

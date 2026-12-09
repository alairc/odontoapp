# ADR-0004 — Multi-tenancy por `clinic_id` com Row Level Security

- **Status:** Aceito
- **Data:** 2026-12-09
- **RNs relacionadas:** RN-IAM-001, RN-IAM-006, RN-BKO-027, RN-BKO-028, RN-BKO-033 a RN-BKO-035

## Contexto

O legado separa as clínicas por `dealer_id`, mas o filtro é esquecido em vários pontos: consultas sem o filtro, IDs sequenciais expostos e rotas que aceitam o ID de outra clínica (S-02). Um único esquecimento expõe prontuário de pacientes de outra clínica, que é dado de saúde (LGPD, dado sensível).

Requisitos:
- isolamento total entre contas (RN-IAM-001), com recurso de outra conta respondendo 404;
- o backoffice vê contas e assinaturas de todas as clínicas, mas **nunca** dados de pacientes ou do prontuário (RN-BKO-027, RN-BKO-028);
- processos agendados que cruzam contas: geração de faturas e inadimplência (PRD-009), exportação e anonimização de conta encerrada (RN-BKO-031 a RN-BKO-034);
- o link de anamnese (RN-PRO-016) chega sem usuário logado.

## Decisão

1. **Banco único, schemas por módulo (ADR-0001), coluna `clinic_id uuid not null` em toda tabela de negócio** que pertence a uma conta, presente em todos os índices únicos (ex.: CPF do paciente é único **por clínica**, RN-PAC; CA-PAC-002).
2. **Primeira barreira — aplicação:** o `TenantContext` (Shared) é preenchido uma vez por requisição a partir do usuário autenticado e nunca de parâmetro da requisição. Repositórios de módulos com dados de conta exigem o `TenantContext` e filtram por `clinic_id`; não existe método de repositório "sem tenant" no papel da aplicação.
3. **Segunda barreira — PostgreSQL RLS** em toda tabela com `clinic_id`:

   ```sql
   ALTER TABLE patients.patients ENABLE ROW LEVEL SECURITY;
   ALTER TABLE patients.patients FORCE ROW LEVEL SECURITY;
   CREATE POLICY tenant_isolation ON patients.patients
     USING (clinic_id = current_setting('app.clinic_id', true)::uuid)
     WITH CHECK (clinic_id = current_setting('app.clinic_id', true)::uuid);
   ```

   - O `TenantContext` grava `app.clinic_id` na conexão no início da requisição (e de cada job) e limpa no fim. PHP-FPM sem conexão persistente; workers da fila limpam a variável entre jobs; não se usa pooler em modo transação.
   - **Falha fechada:** sem `app.clinic_id`, `current_setting(..., true)` é `NULL` e nenhuma linha é lida nem gravada.
4. **Papéis de banco** (cada processo conecta com o papel mínimo):

   | Papel | Usado por | RLS | Acesso |
   |---|---|---|---|
   | `odonto_migrator` | Migrations no deploy | Dono das tabelas | DDL |
   | `odonto_app` | API, SPA, filas da aplicação | **Aplicada** (sem `BYPASSRLS`, não é dono) | DML nas tabelas dos módulos; sem acesso ao schema `backoffice` |
   | `odonto_backoffice` | Requisições do backoffice (ADR-0016) | Ignorada nas tabelas a que tem acesso | Só `clinics`, `subscriptions`, `backoffice`, colunas não sensíveis de `identity` e as visões de contagem de uso; **nenhum `GRANT`** em `patients`, `clinical`, `scheduling`, `treatment`, `receivables` |
   | `odonto_system` | Jobs agendados que cruzam contas: faturas, inadimplência, exportação e anonimização de conta encerrada, ETL | `BYPASSRLS` | O necessário a cada job; usado só por classes listadas em `config/system-jobs.php` |

5. **Resolução do tenant sem login:** o link de anamnese resolve a clínica por uma tabela de tokens (`clinical.anamnesis_link_tokens`: hash do token → `clinic_id`, `patient_id`, validade) lida por uma função `SECURITY DEFINER` que só devolve esses três campos para um hash válido; depois o `TenantContext` é preenchido e o resto segue com RLS. O mesmo padrão vale para convites (RN-IAM-010).
6. **IDs:** UUIDv7 em todo recurso exposto; IDs sequenciais do legado ficam só em coluna `legacy_id` interna (ADR-0009).
7. **Recurso de outra conta responde 404**, nunca 403: a RLS faz a linha "não existir" para o papel `odonto_app`.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Só filtro na aplicação (como o legado) | Um esquecimento vira vazamento de prontuário (S-02); não há segunda barreira |
| Banco por clínica | Migrations, backups e conexões multiplicados pelo número de clínicas; relatórios do backoffice e jobs de faturamento ficam caros; desproporcional para o porte |
| Schema por clínica | Mesmo custo de migrations por tenant, e conflita com o schema por módulo (ADR-0001) |
| Pacote de tenancy pronto (stancl/tenancy etc.) | Focado em banco/schema por tenant ou em escopo Eloquent; não usamos Eloquent nos repositórios e queremos a RLS como barreira explícita |
| `SET LOCAL` só dentro de transação | Leituras fora de transação ficariam sem tenant; definir na conexão por requisição cobre leituras e escritas, com falha fechada se faltar |

## Consequências

- **Positivas:** um bug de filtro na aplicação não vaza dados (a RLS devolve zero linhas); o backoffice é impedido **pelo banco** de ler dados clínicos, não só por convenção; IDs não adivinháveis.
- **Negativas / custos:** cada tabela nova precisa de `clinic_id`, política e teste; os jobs que cruzam contas precisam de papel próprio e lista explícita; depurar consultas exige lembrar da variável `app.clinic_id`; o pooler de conexões fica limitado ao modo sessão.
- **Passa a ser obrigatório:** migration que cria tabela com `clinic_id` cria a política RLS no mesmo arquivo; todo job declara se roda por conta (preenche o `TenantContext` a partir do evento) ou como sistema (listado em `config/system-jobs.php`).

## Conformidade

- Integration `RlsCoverageTest`: consulta o catálogo do PostgreSQL e falha se existir tabela com coluna `clinic_id` sem RLS habilitada e forçada, ou sem a política `tenant_isolation`.
- Integration: com `app.clinic_id` da clínica A, ler e gravar linhas da clínica B não retorna nada e falha no `WITH CHECK`; sem `app.clinic_id`, nenhuma linha.
- Feature **gerado por rota** (S-02): para cada rota da API com parâmetro de recurso, cria o recurso na clínica B, chama como usuário da clínica A e espera 404.
- Integration: o papel `odonto_backoffice` recebe `permission denied` ao ler `patients`, `clinical`, `scheduling`, `treatment` e `receivables`.
- Architecture: só as classes listadas em `config/system-jobs.php` usam a conexão `pgsql_system`; nenhum código lê `clinic_id` de parâmetro de requisição para preencher o `TenantContext`.

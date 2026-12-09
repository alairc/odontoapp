# ADR-0015 — Autorização por permissões com ponto único de checagem

- **Status:** Aceito
- **Data:** 2026-12-09
- **Decisões do dono do produto:** D-003, D-004
- **RNs relacionadas:** RN-IAM-014, RN-IAM-020 a RN-IAM-030, RN-PLA-002, RN-PLA-005, RN-FIN-009, RN-REL-002, RN-PRO (uso de `clinical.*`)

## Contexto

O legado tem papéis e permissões no banco, mas não os aplica: a maior parte das telas e rotas não verifica nada no servidor, e o que existe está espalhado por controllers e views (S-08). Permissões ficam em cache na sessão e só mudam com novo login (S-09).

O dono do produto decidiu (D-004): **todos os usuários recebem todas as permissões por padrão**; o catálogo existe e é verificado; o titular e os Profissionais podem restringir as permissões dos outros. O modelo precisa evoluir depois para perfis, escopo ("só os próprios pacientes"), padrões por conta e filiais (PRD-001 §2.4) **sem reescrever os casos de uso**.

## Decisão

1. **Permissão = chave estável `<área>.<ação>`**, declarada pelo módulo dono em `Contracts/Permissions.php` e reunida num registro central em `IdentityAccess`. Catálogo da v1 (20 chaves, PRD-001 §2.3): `patients.manage`, `patients.delete`, `schedule.manage`, `schedule.configure`, `clinical.view`, `clinical.write`, `clinical.documents`, `plans.view`, `plans.create`, `plans.edit_any`, `plans.delete_any`, `plans.change_responsible`, `payments.manage`, `reports.financial`, `reports.view`, `catalog.manage`, `users.view`, `users.create`, `users.edit`, `users.delete`. Uma chave publicada não muda de significado (RN-IAM-030).
2. **Ponto único de checagem:** a interface `Authorizer` fica em `IdentityAccess\Contracts`, e a implementação na `Application` do mesmo módulo. Os casos de uso recebem o `Actor` (usuário, clínica, tipo, se é titular) e chamam:

   ```php
   $this->authorizer->check($actor, Permission::PlansEditAny, $plan);
   ```

   - sem permissão → `DomainException` `NotAllowed` com `code = FORBIDDEN` e a permissão que falta (403, RN-IAM-020);
   - a checagem fica **dentro do caso de uso**, para valer igual na API, em jobs e em comandos. Controller e front não decidem.
3. **Armazenamento por concessão explícita:** `identity.user_permissions (clinic_id, user_id, permission_key, granted_by, granted_at)`.
   - usuário novo recebe **todas** as chaves do catálogo (RN-IAM-021);
   - permissão nova entra no catálogo junto com uma migration que a concede a todos os usuários existentes, a menos que o ADR que a introduz diga o contrário;
   - restringir = remover a concessão; a remoção e a concessão gravam auditoria (RN-IAM-028).
4. **Regras fixas no `Authorizer`, fora do catálogo:**
   - o **titular** tem todas as permissões, sempre, e ninguém altera as dele (RN-IAM-014, RN-IAM-023);
   - **gerir permissões e mudar tipo de usuário** é prerrogativa do titular e de Profissionais (RN-IAM-022, RN-IAM-024), e ninguém altera as próprias permissões (RN-IAM-023). Não é uma chave do catálogo: está no caso de uso de `IdentityAccess`;
   - **regras por recurso** são declaradas pelo módulo dono como `ResourceRule`: por exemplo, o responsável pelo plano edita e exclui o próprio plano mesmo sem `plans.edit_any`/`plans.delete_any`, se tiver `plans.view` (RN-IAM-025). O `Authorizer` pergunta à regra do módulo, que recebe o recurso já carregado.
5. **Leitura a cada requisição** (RN-IAM-027): as permissões do usuário são lidas do banco uma vez por requisição e memorizadas só durante ela; não há cache na sessão. Mudança vale na próxima requisição, sem novo login.
6. **Leitura pelo front:** `GET /api/v1/me/permissions` devolve as chaves efetivas (RN-IAM-029). A tela de usuário agrupa por área a partir do registro central.
7. **Preparado para evoluir** (PRD-001 §2.4), sem mudar a assinatura de `check()`:
   - **perfis**: conjuntos nomeados de chaves aplicados ao usuário; a concessão efetiva continua sendo a união calculada pelo `Authorizer`;
   - **escopo**: uma `ResourceRule` nova por módulo (ex.: "só pacientes atendidos por mim");
   - **padrões por conta**: a concessão inicial passa a vir da configuração da conta em vez de "todas";
   - **filiais**: o `Actor` ganha a unidade, e as regras de recurso passam a considerá-la.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| `spatie/laravel-permission` | Modelo de papéis em Eloquent, com cache próprio, pensado para checagem em controller/middleware; queremos a checagem no caso de uso, sem Eloquent no domínio e sem cache entre requisições |
| Gates e Policies do Laravel direto no controller | Fica fora do caso de uso; jobs e comandos escapariam da checagem, como no legado |
| Guardar só as **negações** (lista do que foi retirado) | Faria permissões novas nascerem concedidas automaticamente, mas complica perfis e auditoria; com concessão explícita, a migration de cada permissão nova deixa a decisão registrada |
| Papéis fixos (Admin, Dentista, Recepção) | É o que o legado tinha e não aplicava; a D-004 pede permissões ajustáveis por usuário |
| "Gerir permissões" como chave do catálogo | Qualquer um com a chave poderia se dar todas as outras; a prerrogativa fica presa ao titular e ao tipo Profissional |

## Consequências

- **Positivas:** uma única forma de autorizar em toda a aplicação; a ausência de checagem vira falha de teste; mudanças valem na hora; perfis e escopo entram depois sem tocar nos casos de uso.
- **Negativas / custos:** uma consulta de permissões por requisição (pequena, indexada por `user_id`); toda permissão nova exige migration de concessão e decisão registrada; regras por recurso exigem carregar o recurso antes de checar.
- **Passa a ser obrigatório:** todo caso de uso que muda ou lê dado de conta declara a permissão exigida ou se é público, e chama o `Authorizer`.

## Conformidade

- Architecture: todo caso de uso em `Application/UseCase` tem o atributo `#[RequiresPermission(...)]` ou `#[NoPermissionRequired(reason: '...')]`; nenhum controller usa `Gate`, `can()` ou `authorize()`.
- Feature **gerado por rota** (S-08): para cada rota cujo caso de uso exige permissão, um usuário sem essa permissão recebe 403 `FORBIDDEN` com a chave que falta; com a permissão, não recebe 403.
- Unit: o registro central tem exatamente as 20 chaves da v1, todas no formato `<área>.<ação>`.
- Unit (datasets): titular sempre passa; ninguém altera as próprias permissões nem as do titular; Colaborador não altera permissões; responsável pelo plano edita o próprio plano sem `plans.edit_any`.
- Feature (S-09): retirar uma permissão faz a próxima requisição do mesmo usuário, na mesma sessão, receber 403.
- Integration: concessão e remoção gravam auditoria com quem, para quem, qual chave e quando.

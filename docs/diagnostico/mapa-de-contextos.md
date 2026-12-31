# Mapa de contextos

Proposta de **bounded contexts** para o novo sistema, derivada das tabelas, telas e vocabulário do legado. Cada contexto vira um módulo (`src/<Modulo>/`) com schema PostgreSQL próprio, conforme o ADR-0001.

## 1. Contextos propostos

| Módulo | Schema | Responsabilidade | PRD |
|---|---|---|---|
| `IdentityAccess` | `identity` | Usuários, autenticação, perfis, permissões, vínculo usuário ↔ clínica | PRD-001 |
| `Clinics` | `clinics` | A clínica (tenant): dados cadastrais, profissionais habilitados a ter agenda, preferências | PRD-001 |
| `Patients` | `patients` | Cadastro do paciente, endereço, contato, convênio do paciente | PRD-002 |
| `Scheduling` | `scheduling` | Agendamentos, compromissos, bloqueios, grade de horários por profissional, feriados | PRD-003 |
| `ClinicalRecords` | `clinical` | Prontuário: evoluções, anamnese, solicitações e resultados de exames, receitas e atestados, e os modelos usados para gerá-los | PRD-004 |
| `Catalog` | `catalog` | Procedimentos, grupos de procedimentos, convênios / tabelas de preço | PRD-005 |
| `TreatmentPlans` | `treatment` | Plano de tratamento / orçamento e seus itens | PRD-006 |
| `Receivables` | `receivables` | Parcelas, pagamentos, inadimplência | PRD-006 |
| `Reporting` | `reporting` | Painel e relatórios, alimentados por projeções (read models) a partir de eventos | PRD-007 |
| `Notifications` | `notifications` | Avisos por e-mail da plataforma, com registro e novas tentativas (PRD-010, ADR-0012). E-mail com link secreto sai pelo módulo dono | Fase 9 |
| `Subscriptions` | `subscriptions` | Planos de assinatura, cadastro pelo site, aprovação no backoffice, assinatura da clínica, limites, suspensão | PRD-009 (**novo**, não existe no legado) |
| `Backoffice` | `backoffice` | Operadores do backoffice, 2FA, auditoria imutável do backoffice (ADR-0001, ADR-0016) | PRD-008 |
| `Migration` | `migration` | Importa os dados do legado, uma clínica por vez; temporário, sai depois da última (ADR-0009) | PRD-011 |

> **Por que separar `TreatmentPlans` de `Receivables`?** No legado, plano e parcelas são editados juntos e as parcelas são apagadas e recriadas a cada edição do plano, o que apaga o histórico de pagamentos (ver [problemas conhecidos](problemas-conhecidos.md)). Separar força a regra: o plano define *o que* será feito e *quanto custa*; o financeiro controla *o que foi cobrado e pago*. A ligação é pelo evento `TreatmentPlanApproved` (V1) e por referência de ID.

## 2. Dono de cada tabela do legado

| Tabela legada | Dono no novo sistema | Observação |
|---|---|---|
| `dealers` | `Clinics` | Vira `clinics.clinics` |
| `users` | `IdentityAccess` | `type` e `color_schedule` se dividem: tipo → perfil; cor da agenda → `Scheduling` (por profissional) |
| `roles`, `role_user` | `IdentityAccess` | Viram permissões por capacidade |
| `table_employee` (`cro`) | `Clinics` | Nunca usada no legado; o CRO do profissional será necessário na receita (ver PRD-004) |
| `password_resets` | `IdentityAccess` | Infra do Laravel |
| `customers` | `Patients` | |
| `states`, `cities` | `Shared` (dados de referência) | Somente leitura; podem virar um VO `Address` + tabela de referência no schema `shared` |
| `schedule` | `Scheduling` | |
| `schedule_config_hours` | `Scheduling` | |
| `holidays` | `Scheduling` | Passa a ter abrangência (nacional/estadual/municipal) e clínica opcional |
| `evolutions` | `ClinicalRecords` | |
| `category_base_evolutions`, `base_evolutions` | `ClinicalRecords` | Modelos de texto de evolução |
| `anamnesis` | `ClinicalRecords` | |
| `exam_groups`, `exams` | `ClinicalRecords` | Catálogo de exames solicitáveis |
| `customer_exams`, `customer_exam_files` | `ClinicalRecords` | Solicitação de exames e arquivos de resultado |
| `prescriptions` | `ClinicalRecords` | Modelos de receita |
| `customer_prescriptions` | `ClinicalRecords` | Receitas e atestados emitidos |
| `procedures`, `groups` | `Catalog` | |
| `healthinsurances` | `Catalog` | Convênio como tabela de preço |
| `plans`, `plan_procedures`, `plan_procedure` (pivô morta) | `TreatmentPlans` | `plan_procedure` nunca é usada; descartar |
| `installments` | `Receivables` | |
| `activity_log` | `Shared` (auditoria) | Substituída por `AuditTrail` gravado no caso de uso |
| `failed_jobs` | Infra | |

## 3. Quem lê dados de quem (hoje, via `JOIN`)

Essas leituras cruzadas viram **Contracts** (consulta síncrona) ou **projeções locais** alimentadas por eventos.

| Leitor | Lê de | Uso no legado | Como fica |
|---|---|---|---|
| Agenda | `customers` (nome) | Grade semanal mostra o nome do paciente | Projeção `scheduling.patient_directory` (id, nome, celular) atualizada por `PatientRegistered/PatientUpdated/PatientRemoved` |
| Agenda | `users` (nome, cor, tipo) | Lista de agendas por profissional | Projeção `scheduling.professionals` alimentada por `Clinics` |
| Planos | `customers`, `users` | Lista de planos com nome do paciente e do responsável | Projeções locais em `treatment` |
| Planos | `procedures`, `healthinsurances` | Montagem do plano | `Catalog\Contracts\ProcedureCatalog` (síncrono) e **snapshot** de descrição e valor no item do plano |
| Financeiro | `plans`, `customers`, `users` | Inadimplência, painel | Projeções em `receivables` a partir de `TreatmentPlanApproved` |
| Relatórios | `customers`, `plans`, `installments`, `schedule`, `plan_procedures`, `users` | 4 relatórios e painel com SQL bruto | Read models em `reporting` alimentados por eventos de todos os módulos |
| Prontuário | `customers` | Texto do atestado com o nome do paciente | `Patients\Contracts\PatientDirectory` (síncrono) |

## 4. Mapa de relacionamento (resumo)

```
IdentityAccess ──(UserInvited, UserRoleChanged)──▶ Clinics
Clinics ──(ProfessionalEnabled/Disabled)──▶ Scheduling, TreatmentPlans, Reporting
Patients ──(PatientRegistered/Updated/Removed)──▶ Scheduling, ClinicalRecords, TreatmentPlans, Receivables, Reporting
Catalog ◀──(consulta síncrona)── TreatmentPlans
Scheduling ──(AppointmentConfirmed, AppointmentMissed…)──▶ Reporting, Notifications
TreatmentPlans ──(TreatmentPlanApproved/Changed/Cancelled)──▶ Receivables, Reporting
Receivables ──(InstallmentPaid, InstallmentOverdue)──▶ Reporting, Notifications
Subscriptions ──(SubscriptionSuspended/Reactivated)──▶ IdentityAccess (bloqueio de acesso)
```

## 5. Ordem sugerida de construção

1. **Shared kernel + `IdentityAccess` + `Clinics` + `Subscriptions` + backoffice**: sem eles nenhuma conta nasce (cadastro no site → aprovação no backoffice → titular loga). Mínimo necessário.
2. **`Patients`**: poucas regras, base para todo o resto.
3. **`Scheduling`**: maior uso diário; regras de grade, bloqueio e status bem delimitadas.
4. **`ClinicalRecords`**: prontuário (dado sensível, exige auditoria e armazenamento privado de arquivos).
5. **`Catalog` → `TreatmentPlans` → `Receivables`**: o trecho mais acoplado e com mais bugs no legado. Fica para depois, quando a fundação estiver estável.
6. **`Reporting`**, **`Notifications`**, cobrança automática da assinatura (se Q-ASS-02 decidir por gateway).

A ordem final será registrada em ADR quando a parte técnica for detalhada.

# PRD-000 — Visão geral do OdontoApp

## 1. Problema

Clínicas odontológicas pequenas e médias precisam, num só lugar, de: agenda por dentista, ficha do paciente com prontuário (evoluções, anamnese, exames, receitas e atestados), orçamento/plano de tratamento e controle do que o paciente pagou e deve. O legado resolve isso para **uma** clínica, com isolamento frágil entre clínicas e sem cobrança. O novo sistema é um **SaaS multi-clínica**.

## 2. Objetivos

1. Preservar todas as funcionalidades usadas hoje (ver [inventário](../diagnostico/inventario-legado.md#6-funcionalidades-encontradas-mapa-de-telas)).
2. Isolamento garantido entre clínicas (tenant) e tratamento de dados de saúde conforme a LGPD.
3. Prontuário confiável: nada clínico se perde ou é alterado sem rastro.
4. Separar plano de tratamento de financeiro, para não perder histórico de pagamentos.
5. Gerir as contas das clínicas por um backoffice separado, restrito por senha e IP ([PRD-008](PRD-008-backoffice.md)).
6. Permissões verificadas no servidor, todas liberadas por padrão e restringíveis pelo titular e pelos dentistas ([PRD-001](PRD-001-identidade-e-acesso.md#23-permissões)).
8. Cadastro de clínicas pelo site com escolha de plano de assinatura e ativação só após aceite no backoffice ([PRD-009](PRD-009-assinaturas.md)).
7. Corrigir todas as falhas do legado, cada uma com teste Pest ([plano de correções](../qualidade/plano-de-correcoes-e-testes.md)).

## 3. Fora do escopo da primeira versão

- Odontograma gráfico, TISS/faturamento de convênio, emissão de NFS-e, estoque, comissões de dentistas, lembretes automáticos por WhatsApp (ficam no roadmap; o PRD de `Notifications` será escrito depois).

## 4. Personas

| Persona | No legado | Faz |
|---|---|---|
| **Titular da conta** | `type = 9` (admin), que deixa de existir | Dono da conta da clínica; tem todas as permissões dentro da própria conta e nada fora dela |
| **Profissional (dentista)** | `type = 2` | Tem agenda própria; registra evoluções, anamnese, exames, receitas; é responsável por planos. O que mais pode fazer depende das permissões |
| **Colaborador (recepção, financeiro)** | `type = 1` ("Usuário do sistema") | Agenda, cadastra pacientes, registra pagamentos, conforme as permissões |
| **Paciente** | Só pelo link de anamnese | Preenche a anamnese online |
| **Operador do backoffice** | Não existe | Equipe do OdontoApp: cria, suspende e administra contas num backoffice separado (senha + IP autorizado), sem acesso a dados de pacientes |

Não existe "admin da plataforma" dentro da aplicação das clínicas.

## 5. Glossário

| Termo (pt-BR) | Termo no código novo | No legado | Definição |
|---|---|---|---|
| Clínica | `Clinic` | `dealer` | O cliente do SaaS (tenant). Todo dado de negócio pertence a uma clínica |
| Usuário | `User` | `users` | Pessoa que acessa o sistema; pertence a uma ou mais clínicas |
| Profissional / dentista | `Professional` | `users.type = 2` | Usuário que atende e tem agenda |
| Paciente | `Patient` | `customer` | Pessoa atendida pela clínica |
| Agendamento / atendimento | `Appointment` | `schedule.type = 0` | Horário reservado para um paciente com um profissional |
| Compromisso | `Commitment` | `schedule.type = 1` | Horário ocupado sem paciente (reunião, curso) |
| Bloqueio pontual | `TimeBlock` | `schedule.type = 2` | Horário fechado numa data específica |
| Grade de bloqueios | `WeeklyBlockedSlots` | `schedule_config_hours` | Horários que se repetem toda semana fechados para o profissional |
| Evolução | `ClinicalNote` | `evolutions` | Registro do que foi feito/observado numa sessão |
| Anamnese | `Anamnesis` | `anamnesis` | Questionário de saúde geral e bucal do paciente |
| Solicitação de exame | `ExamRequest` | `customer_exams` | Pedido de exames feito ao paciente; recebe os arquivos de resultado |
| Receita / atestado | `Prescription` / `MedicalCertificate` | `customer_prescriptions` | Documento emitido ao paciente e impresso |
| Modelo de receita | `PrescriptionTemplate` | `prescriptions` | Medicamento pré-cadastrado com concentração, apresentação e posologia |
| Procedimento | `Procedure` | `procedures` | Item da tabela de preços da clínica |
| Convênio / tabela | `PriceTable` | `healthinsurances` | "Particular" ou um convênio; define o preço dos procedimentos |
| Plano de tratamento | `TreatmentPlan` | `plans` | Conjunto de procedimentos propostos ao paciente, com valor total |
| Plano de assinatura | `SubscriptionPlan` | Não existe | O que a clínica contrata do OdontoApp (preço e limites). Não confundir com plano de tratamento |
| Titular da conta | `AccountOwner` | `type = 9` | Usuário criado com a conta; tem todas as permissões dela |
| Permissão | `Permission` | `roles` | Chave `<área>.<ação>` que libera uma ação; todas concedidas por padrão |
| Orçamento | `TreatmentPlan` em rascunho | `plans.payment_type = 9` | Plano ainda não aprovado pelo paciente |
| Parcela | `Installment` | `installments` | Valor a receber com vencimento |
| Responsável pelo plano | `responsibleProfessional` | `plans.responsible_id` | Dentista que responde pelo plano |

## 6. Regras gerais (valem para todos os módulos)

| ID | Regra | Status |
|---|---|---|
| RN-GER-001 | Todo registro de negócio pertence a exatamente uma clínica, definida pelo contexto autenticado, nunca pelo corpo da requisição. | Corrigida (legado: `dealer_id` manual, com falhas) |
| RN-GER-002 | Um usuário nunca vê, altera ou deduz a existência de dados de outra clínica. Tentar acessar um ID de outra clínica responde "não encontrado". | Corrigida |
| RN-GER-003 | Datas são exibidas e digitadas em `dd/mm/aaaa` e horários em `HH:mm`, no fuso da clínica (padrão `America/Sao_Paulo`); internamente, UTC. | Corrigida (legado sem fuso) |
| RN-GER-004 | Valores em reais com 2 casas, exibidos `R$ 1.234,56`; internamente em centavos inteiros. | Corrigida (legado `float`) |
| RN-GER-005 | Exclusões de cadastro são lógicas (o registro some das listas, mas fica para auditoria). Dados clínicos seguem regras próprias (PRD-004). | Mantida |
| RN-GER-006 | Toda alteração de estado registra quem fez e quando (auditoria). | Mantida (legado: `activity_log`, `created_by`/`updated_by`/`deleted_by`) |
| RN-GER-007 | Listas são paginadas (legado: 25 por página em pacientes/planos/usuários, 50 em catálogos). | Mantida |
| RN-GER-008 | Mensagens ao usuário em pt-BR. Erros de regra trazem código estável e todas as violações de uma vez. | Nova |
| RN-GER-009 | Dados de saúde (anamnese, evoluções, exames, receitas) são dados pessoais sensíveis (LGPD art. 11): só usuários da própria clínica os acessam, toda leitura e escrita é auditada, e o backoffice nunca os vê. O acesso exige `clinical.view`, concedida a todos por padrão e que pode ser retirada (PRD-001 §2.3). | Nova |
| RN-GER-010 | Toda falha do legado listada em [problemas conhecidos](../diagnostico/problemas-conhecidos.md) é corrigida na nova versão e coberta por teste Pest que cita a RN e o código da falha. | Nova (decisão 2026-12-09) |

## 7. Módulos

Ver o [mapa de contextos](../diagnostico/mapa-de-contextos.md). Cada PRD seguinte cobre um ou dois módulos.

## 8. Métricas de sucesso

- 100% das funcionalidades do inventário disponíveis no novo sistema antes de desligar o legado.
- Dados do legado migrados com conferência automática (contagens e somas financeiras batendo por clínica).
- Nenhum acesso cruzado entre clínicas nos testes de isolamento.

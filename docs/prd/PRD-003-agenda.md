# PRD-003 — Agenda

Módulo: `Scheduling`. Sigla: `RN-AGE`.

## 1. Como funciona hoje (legado)

- **Uma agenda por dentista** (usuário tipo Dentista). O menu "Agenda" lista os dentistas; o escolhido fica na sessão. Sem escolha, abre a do primeiro dentista da clínica.
- **Visão semanal**, segunda a sexta (sábado está no código, comentado), em **slots de 30 minutos das 08:00 às 19:00** (23 linhas). Navegação: semana anterior, próxima, semana atual, "ir para data". A semana vista fica na sessão.
- Cada célula mostra: os agendamentos que cobrem aquele slot (com a cor do dentista, o horário, as 14 primeiras letras do nome do paciente e um indicador de status), o nome do feriado, um cadeado (horário bloqueado) ou "livre". Clicar numa célula livre abre o formulário com data e hora preenchidas e fim = início + 30 min.
- **Três tipos de registro** (`schedule.type`):
  - `0` **Novo atendimento**: exige paciente;
  - `1` **Compromisso**: sem paciente, com descrição; pode ter "data final", e aí é criado **um registro por dia** do intervalo, no mesmo horário;
  - `2` **Bloquear horário**: fecha o horário numa data; aparece com cadeado.
- Horários de início e fim escolhidos numa lista fixa (08:00…19:00). Ao escolher a data, o navegador consulta os horários já ocupados do dentista naquele dia e desabilita as opções, listando os agendamentos do dia.
- **Status** do agendamento: `0` Agendado, `1` Confirmado, `2` Cancelado, `3` Lembrete, `4` Faltou. Qualquer status pode ir para qualquer outro. Mensagens: "Horário agendado/confirmado/cancelado com sucesso", "Lembrete salvo", "Marcado como falta".
- **Remarcar**: muda data, hora de início e de fim.
- **Observação**: pode ser editada a qualquer momento (em compromissos, a observação é o título exibido).
- **Excluir**: exclusão lógica.
- **Configuração de horários** (menu Configurações → Agenda): por dentista, marca-se em uma grade dia-da-semana × horário os slots **bloqueados toda semana**. Salvar substitui a configuração inteira. O bloqueio vale para datas a partir do dia em que foi configurado.
- **Feriados**: tabela global com feriados nacionais e municipais de 2024–2025; o nome aparece nas células livres do dia. Não impede agendar.
- **Atalhos**: do agendamento, o ícone de pasta abre a ficha do paciente; da ficha, "Voltar para agenda".

## 2. Regras de negócio

### 2.1 Grade e horários

| ID | Regra | Status |
|---|---|---|
| RN-AGE-001 | Cada profissional tem a própria agenda. Agendar sempre exige um profissional. | Mantida |
| RN-AGE-002 | A grade de cada profissional define **dias da semana de atendimento**, **horário de início e fim do expediente** e **duração do slot** (padrão: segunda a sexta, 08:00–19:00, 30 min). Mudar a duração do slot segue a RN-AGE-007: vale a partir de uma data, e os agendamentos que não cabem nos limites novos são listados para remarcar. | Corrigida (legado: fixo no código) + D-064 |
| RN-AGE-003 | Início e fim de um agendamento caem em limites de slot; o fim é maior que o início. Duração padrão de um novo agendamento = 1 slot. | Mantida |
| RN-AGE-004 | O horário final é **exclusivo**: um atendimento 09:00–10:00 ocupa os slots 09:00 e 09:30, e 10:00 fica livre. | Corrigida (legado: inclusivo até o id 702 e exclusivo depois) |
| RN-AGE-005 | Um agendamento começa e termina no mesmo dia. | Mantida |
| RN-AGE-006 | Qualquer dia da semana, **sábado e domingo inclusive**, pode ser dia de atendimento, e **cada dia tem o próprio horário** de início e fim (ex.: segunda a sexta 08:00–19:00, sábado 08:00–12:00). Intervalos dentro do dia (ex.: almoço) são feitos com bloqueio semanal (RN-AGE-020). A configuração é por agenda de profissional. Agendar fora do expediente do dia é recusado com `OUTSIDE_WORKING_HOURS`. | Nova (D-021; legado: sábado comentado no código, horário único) |
| RN-AGE-007 | Mudar a grade vale a partir de uma data escolhida e **não apaga nem move** agendamentos já marcados. Se algum ficar fora do novo expediente, o sistema lista esses agendamentos para a clínica remarcar ou manter. | Nova (D-021) |

### 2.2 Criar, remarcar e conflitos

| ID | Regra | Status |
|---|---|---|
| RN-AGE-010 | Não pode haver dois registros ativos sobrepostos na agenda do mesmo profissional. "Ativo" = qualquer status exceto Cancelado e Faltou. A verificação é feita no servidor, de forma segura contra concorrência. Exceção: registro passado vindo do legado (RN-MIG-032). | Corrigida (legado: só o navegador evitava) |
| RN-AGE-011 | Agendamento do tipo **atendimento** exige paciente ativo da clínica. | Mantida |
| RN-AGE-012 | **Compromisso** não tem paciente; exige descrição (até 300 caracteres). Pode se repetir diariamente até uma data final, gerando um registro por dia; se algum dia tiver conflito, nada é criado e os conflitos são listados. Dias sem atendimento do profissional são pulados e não contam como conflito; num dia de atendimento, horário fora do expediente é conflito. | Mantida + Corrigida (tudo ou nada) + D-063 |
| RN-AGE-013 | **Remarcar** aplica as mesmas verificações de conflito, bloqueio e expediente; não é possível remarcar agendamento Cancelado ou Faltou. | Corrigida |
| RN-AGE-014 | Agendar no passado é permitido (registro retroativo), mas exige confirmação explícita: sem ela, o servidor responde com o aviso `APPOINTMENT_IN_PAST` e nada é criado. | Nova (D-048) |
| RN-AGE-015 | A observação de um agendamento tem até 300 caracteres e pode ser editada em qualquer status. | Mantida |
| RN-AGE-016 | Se o paciente já tem atendimento ativo em horário sobreposto, em outra agenda, o sistema avisa (`PATIENT_DOUBLE_BOOKED`, com o agendamento existente) e só cria com confirmação explícita. Cobre o atendimento conjunto de dois profissionais. Na mesma agenda, vale a RN-AGE-010. | Nova (D-048) |
| RN-AGE-017 | **Atendimento recorrente**: ao criar um atendimento, pode-se repetir toda semana, a cada 2 ou 4 semanas, ou todo mês no mesmo dia, até **12 vezes** contando a primeira. Antes de confirmar, uma prévia lista cada data: datas com conflito, bloqueio, fora do expediente ou inexistentes no mês (ex.: 31) são puladas; feriado só avisa. As datas livres são criadas como agendamentos **independentes** (mudar ou cancelar um não afeta os outros). Diferente do compromisso repetido (RN-AGE-012), não é tudo ou nada. | Nova (D-048) |

### 2.3 Bloqueios

| ID | Regra | Status |
|---|---|---|
| RN-AGE-020 | Horário bloqueado (pela grade semanal ou por bloqueio pontual) **não aceita** agendamento nem compromisso. | Corrigida (legado: bloqueio só visual) |
| RN-AGE-021 | **Bloqueio semanal**: conjunto de (dia da semana, slot) por profissional, com data de início de vigência; alterar a grade cria nova vigência a partir de uma data escolhida (padrão: hoje), sem afetar o passado. | Mantida (vigência pela data de criação) + Corrigida (versões) |
| RN-AGE-022 | **Bloqueio pontual**: intervalo de horário numa data (ou intervalo de datas) com motivo opcional (ex.: "Congresso"). | Mantida (tipo 2) + Corrigida (intervalo) |
| RN-AGE-023 | Criar bloqueio sobre horário que já tem agendamentos ativos é permitido, mas a resposta lista os agendamentos afetados para a recepção remarcar. | Nova |

### 2.4 Status

Máquina de estados do agendamento:

| De \ Para | Agendado | Confirmado | Cancelado | Faltou | Atendido |
|---|---|---|---|---|---|
| **Agendado** | — | ✔ | ✔ | ✔ | ✔ |
| **Confirmado** | ✔ | — | ✔ | ✔ | ✔ |
| **Cancelado** | ✔ (se o horário estiver livre) | — | — | — | — |
| **Faltou** | ✔ | — | — | — | — |
| **Atendido** | — | ✔ (só no mesmo dia, com motivo — RN-AGE-036) | — | — | — |

| ID | Regra | Status |
|---|---|---|
| RN-AGE-030 | Os status são: Agendado, Confirmado, Cancelado, Faltou e **Atendido**. As transições permitidas são as da tabela acima. | Corrigida (legado: livre; não tinha Atendido — usava "Confirmado" como atendido nos relatórios) (D-020) |
| RN-AGE-031 | "Lembrete" deixa de ser status: vira uma marca no agendamento ("Lembrete feito"), que a recepção marca e desmarca à mão em agendamentos Agendado ou Confirmado, sem mudar o status. A marca guarda quem e quando. Na v1 não há envio automático (WhatsApp, SMS, e-mail) nem confirmação pelo paciente: ficam no roadmap e, quando vierem, preenchem a mesma marca. O painel do agendamento tem o botão **"Lembrar pelo WhatsApp"**, que abre a conversa com o texto pronto (primeiro nome, clínica, dia, hora e profissional, sem dado de saúde). Aparece para quem tem `schedule.manage`, em atendimento futuro Agendado ou Confirmado de paciente com celular. Não marca "Lembrete feito" sozinho: o sistema não sabe se a mensagem foi enviada. Na migração, agendamentos com status Lembrete viram Agendado com a marca. | Corrigida (D-048)+ Ajustada (D-093) |
| RN-AGE-032 | Cancelar e marcar falta liberam o horário. | Nova (consequência de RN-AGE-010) |
| RN-AGE-033 | Marcar Faltou ou Atendido só é possível a partir do horário de início do agendamento. | Nova |
| RN-AGE-034 | Toda mudança de status registra quem e quando, e publica evento (`AppointmentConfirmed`, `AppointmentCancelled`, `AppointmentMissed`, `AppointmentAttended`). | Nova |
| RN-AGE-035 | **Atendido** é o único status que indica comparecimento: os relatórios de pacientes atendidos e de retorno (RN-REL-023) e o painel contam só Atendido, nunca Confirmado. | Nova (D-020) |
| RN-AGE-036 | Atendido marcado por engano pode voltar para Confirmado **só no mesmo dia** do atendimento, com motivo obrigatório; a reversão fica no histórico e publica `AppointmentAttendanceReverted`. Depois desse dia, Atendido é definitivo. | Nova (D-020) |
| RN-AGE-037 | Na migração do legado, agendamentos com status Confirmado e horário já passado viram **Atendido**, preservando o significado que os relatórios do legado davam a eles; os futuros continuam Confirmado. | Nova (D-020, ADR-0009) |

### 2.5 Visualização

| ID | Regra | Status |
|---|---|---|
| RN-AGE-040 | **Feriados** nacionais são carregados pela plataforma todo ano; estaduais e municipais valem para clínicas daquela UF/cidade; a clínica pode cadastrar os próprios (ex.: recesso). Feriado é informativo e, se a clínica quiser, bloqueia o dia. **Na v1 (D-061):** os nacionais são calculados pelo sistema (fixos e Sexta-feira Santa) e a clínica cadastra os próprios, cada um com "bloqueia a agenda" ou "só aviso"; estaduais e municipais vêm depois, mantidos pelo backoffice, e até lá a clínica cadastra os da cidade. | Corrigida (legado: tabela global fixa 2024–2025) + D-061 |
| RN-AGE-041 | A agenda semanal começa na segunda-feira e mostra só os dias de atendimento do profissional; o dia atual é destacado. Também há visão diária. | Mantida + Nova (visão diária) |
| RN-AGE-042 | A semana e o profissional escolhidos são lembrados para o usuário. | Mantida |
| RN-AGE-043 | Agendamentos de pacientes excluídos não aparecem na agenda. | Mantida |
| RN-AGE-044 | Na grade, o compromisso mostra a descrição; o atendimento mostra o nome do paciente e o status (cor); o bloqueio mostra cadeado e motivo. | Mantida |
| RN-AGE-045 | Busca na agenda por nome do paciente, restrita ao profissional e à clínica. | Corrigida |
| RN-AGE-046 | **Visão do dia com vários profissionais lado a lado**: uma coluna por profissional escolhido, na mesma régua de horários. Cada coluna segue a grade, os bloqueios e os feriados do próprio profissional (horário fora do expediente dele aparece fechado). Clicar num horário livre abre o novo agendamento já com o profissional da coluna. A escolha dos profissionais é lembrada para o usuário (como a RN-AGE-042). | Nova (D-053, P-01) |
| RN-AGE-047 | **Profissional removido** (RN-IAM-036): a remoção não é barrada pelos agendamentos. A agenda dele sai da escolha de profissional, e os agendamentos futuros ativos dele aparecem num aviso para a recepção remarcar ou cancelar. Nada é cancelado sozinho. | Nova (D-065) |
| RN-AGE-048 | **Quem vê e quem mexe**: todo usuário da clínica vê todas as agendas, sem chave. Agendar, remarcar, mudar status, observação e lembrete e a lista de espera pedem `schedule.manage`; grade, bloqueios e feriados pedem `schedule.configure`. O profissional não tem exceção na própria agenda. | Nova (D-062) |

### 2.6 Lista de espera

| ID | Regra | Status |
|---|---|---|
| RN-AGE-050 | A clínica mantém uma **lista de espera para encaixe**. Cada pedido tem: paciente ativo (RN-AGE-011), profissional (um específico ou "qualquer"), dias da semana e turno preferidos (opcionais), data limite (opcional) e observação (até 300 caracteres). Cria, edita e remove quem tem `schedule.manage`. | Nova (D-053, P-03) |
| RN-AGE-051 | Quando um horário futuro fica livre (cancelamento, ou remarcação que libera o horário antigo), a agenda mostra nesse horário quantos pedidos da lista combinam com ele (profissional, dia e turno) e lista esses pacientes, do pedido mais antigo para o mais novo. Não há envio automático: a recepção entra em contato (como o lembrete manual da D-048). | Nova (D-053, P-03) |
| RN-AGE-052 | Agendar o paciente a partir da lista usa as mesmas verificações de qualquer agendamento (RN-AGE-010 a RN-AGE-020) e encerra o pedido como "Encaixado". O pedido também pode ser encerrado à mão; depois da data limite, sai da lista sozinho. Pedidos encerrados ficam no histórico do paciente. | Nova (D-053, P-03) |
| RN-AGE-053 | Paciente excluído ou com cadastro bloqueado por pedido de anonimização (RN-PAC-033) sai da lista de espera. | Nova (D-053, P-03) |

## 3. Critérios de aceite

- CA-AGE-001: com um atendimento 09:00–10:00, criar outro 09:30–10:00 no mesmo profissional falha com `APPOINTMENT_CONFLICT` e lista o conflito; criar 10:00–10:30 funciona.
- CA-AGE-002: com a grade bloqueando quarta 12:00, agendar quarta 12:00 falha com `SLOT_BLOCKED`; agendar numa quarta anterior à vigência funciona.
- CA-AGE-003: duas requisições simultâneas para o mesmo slot: exatamente uma é aceita (teste de concorrência).
- CA-AGE-004: cancelar um atendimento e criar outro no mesmo horário funciona.
- CA-AGE-005: compromisso de segunda a sexta 14:00–15:00 com conflito na quarta não cria nenhum dos cinco.
- CA-AGE-006: transição Cancelado → Faltou falha com `INVALID_STATUS_TRANSITION`.
- CA-AGE-007: marcar Atendido antes do horário de início falha; depois funciona. No mesmo dia, voltar para Confirmado com motivo funciona; no dia seguinte falha com `INVALID_STATUS_TRANSITION`.
- CA-AGE-008: um agendamento Confirmado no passado não entra no relatório de pacientes atendidos; um Atendido entra.
- CA-AGE-009: com sábado 08:00–12:00 na grade, agendar sábado 09:00 funciona e sábado 13:00 falha com `OUTSIDE_WORKING_HOURS`; a semana mostra o sábado só para essa agenda.
- CA-AGE-010: reduzir o expediente de sexta para 08:00–12:00 a partir de uma data mantém um atendimento já marcado às 15:00 e o lista como fora do expediente.
- CA-AGE-011: atendimento repetido a cada 4 semanas, 6 vezes, com conflito na terceira data cria 5 agendamentos e informa a data pulada; cancelar o segundo não altera os outros.
- CA-AGE-012: agendar Mariana Lopes às 09:00 na agenda de Dr. Rafael Couto, com ela já marcada às 09:00 com Dra. Maria Teles, responde `PATIENT_DOUBLE_BOOKED` sem confirmação e cria com confirmação.
- CA-AGE-013: na visão lado a lado de 09/12/2026, com Dra. Maria Teles e Dr. Rafael Couto, clicar às 14:00 na coluna do Dr. Rafael abre o novo agendamento com ele já escolhido; um horário fora do expediente dele aparece fechado só na coluna dele.
- CA-AGE-014: com Joana Ribeiro na lista de espera para "qualquer profissional, manhã", cancelar um atendimento de quinta às 09:00 mostra 1 pedido nesse horário; agendá-la ali encerra o pedido como "Encaixado"; um pedido com data limite vencida não aparece.

## 4. Questões em aberto

- ~~Q-AGE-01~~: respondida pela D-020. Status Atendido criado, com transições fixas (RN-AGE-030, RN-AGE-035 a RN-AGE-037).
- ~~Q-AGE-02~~: respondida pela D-048. Marca manual "Lembrete feito" (RN-AGE-031).
- ~~Q-AGE-03~~: respondida pela D-048. Permitido, com confirmação (RN-AGE-014).
- ~~Q-AGE-04~~: respondida pela D-048. Avisa e deixa confirmar (RN-AGE-016).
- ~~Q-AGE-05~~: respondida pela D-021. Sábado e domingo possíveis, com horário próprio por dia, configurado por agenda (RN-AGE-006, RN-AGE-007).
- ~~Q-AGE-06~~: respondida pela D-048. Repetição simples, até 12 vezes (RN-AGE-017).
- ~~Q-AGE-07~~: respondida pela D-048. Não na v1; roadmap (RN-AGE-031).

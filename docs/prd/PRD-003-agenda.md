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
| RN-AGE-002 | A grade de cada profissional define **dias da semana de atendimento**, **horário de início e fim do expediente** e **duração do slot** (padrão: segunda a sexta, 08:00–19:00, 30 min). | Corrigida (legado: fixo no código) |
| RN-AGE-003 | Início e fim de um agendamento caem em limites de slot; o fim é maior que o início. Duração padrão de um novo agendamento = 1 slot. | Mantida |
| RN-AGE-004 | O horário final é **exclusivo**: um atendimento 09:00–10:00 ocupa os slots 09:00 e 09:30, e 10:00 fica livre. | Corrigida (legado: inclusivo até o id 702 e exclusivo depois) |
| RN-AGE-005 | Um agendamento começa e termina no mesmo dia. | Mantida |

### 2.2 Criar, remarcar e conflitos

| ID | Regra | Status |
|---|---|---|
| RN-AGE-010 | Não pode haver dois registros ativos sobrepostos na agenda do mesmo profissional. "Ativo" = qualquer status exceto Cancelado e Faltou. A verificação é feita no servidor, de forma segura contra concorrência. | Corrigida (legado: só o navegador evitava) |
| RN-AGE-011 | Agendamento do tipo **atendimento** exige paciente ativo da clínica. | Mantida |
| RN-AGE-012 | **Compromisso** não tem paciente; exige descrição (até 300 caracteres). Pode se repetir diariamente até uma data final, gerando um registro por dia; se algum dia tiver conflito, nada é criado e os conflitos são listados. | Mantida + Corrigida (tudo ou nada) |
| RN-AGE-013 | **Remarcar** aplica as mesmas verificações de conflito, bloqueio e expediente; não é possível remarcar agendamento Cancelado ou Faltou. | Corrigida |
| RN-AGE-014 | Agendar no passado é permitido (registro retroativo), mas exige confirmação explícita. | Nova — **Em aberto** (Q-AGE-03) |
| RN-AGE-015 | A observação de um agendamento tem até 300 caracteres e pode ser editada em qualquer status. | Mantida |
| RN-AGE-016 | Um paciente pode ter no máximo um atendimento ativo no mesmo horário, mesmo em agendas diferentes. | Nova — **Em aberto** (Q-AGE-04) |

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
| **Atendido** | — | — | — | — | — |

| ID | Regra | Status |
|---|---|---|
| RN-AGE-030 | Os status são: Agendado, Confirmado, Cancelado, Faltou e **Atendido**. As transições permitidas são as da tabela acima. | Corrigida (legado: livre; não tinha Atendido — usava "Confirmado" como atendido nos relatórios) — **Em aberto** (Q-AGE-01) |
| RN-AGE-031 | "Lembrete" deixa de ser status: vira uma marca independente ("lembrete enviado em…"), que no futuro é preenchida pelo módulo de notificações. | Corrigida — **Em aberto** (Q-AGE-02) |
| RN-AGE-032 | Cancelar e marcar falta liberam o horário. | Nova (consequência de RN-AGE-010) |
| RN-AGE-033 | Marcar Faltou ou Atendido só é possível a partir do horário de início do agendamento. | Nova |
| RN-AGE-034 | Toda mudança de status registra quem e quando, e publica evento (`AppointmentConfirmed`, `AppointmentCancelled`, `AppointmentMissed`, `AppointmentAttended`). | Nova |

### 2.5 Visualização

| ID | Regra | Status |
|---|---|---|
| RN-AGE-040 | **Feriados** nacionais são carregados pela plataforma todo ano; estaduais e municipais valem para clínicas daquela UF/cidade; a clínica pode cadastrar os próprios (ex.: recesso). Feriado é informativo e, se a clínica quiser, bloqueia o dia. | Corrigida (legado: tabela global fixa 2024–2025) |
| RN-AGE-041 | A agenda semanal começa na segunda-feira e mostra só os dias de atendimento do profissional; o dia atual é destacado. Também há visão diária. | Mantida + Nova (visão diária) |
| RN-AGE-042 | A semana e o profissional escolhidos são lembrados para o usuário. | Mantida |
| RN-AGE-043 | Agendamentos de pacientes excluídos não aparecem na agenda. | Mantida |
| RN-AGE-044 | Na grade, o compromisso mostra a descrição; o atendimento mostra o nome do paciente e o status (cor); o bloqueio mostra cadeado e motivo. | Mantida |
| RN-AGE-045 | Busca na agenda por nome do paciente, restrita ao profissional e à clínica. | Corrigida |

## 3. Critérios de aceite

- CA-AGE-001: com um atendimento 09:00–10:00, criar outro 09:30–10:00 no mesmo profissional falha com `APPOINTMENT_CONFLICT` e lista o conflito; criar 10:00–10:30 funciona.
- CA-AGE-002: com a grade bloqueando quarta 12:00, agendar quarta 12:00 falha com `SLOT_BLOCKED`; agendar numa quarta anterior à vigência funciona.
- CA-AGE-003: duas requisições simultâneas para o mesmo slot: exatamente uma é aceita (teste de concorrência).
- CA-AGE-004: cancelar um atendimento e criar outro no mesmo horário funciona.
- CA-AGE-005: compromisso de segunda a sexta 14:00–15:00 com conflito na quarta não cria nenhum dos cinco.
- CA-AGE-006: transição Cancelado → Faltou falha com `INVALID_STATUS_TRANSITION`.

## 4. Questões em aberto

- **Q-AGE-01**: Criar o status **Atendido**? Hoje "Confirmado" é usado como "compareceu" pelos relatórios de retorno e de pacientes atendidos.
- **Q-AGE-02**: "Lembrete" hoje é usado como status. Qual o uso real na clínica? (Ex.: "já liguei lembrando".)
- **Q-AGE-03**: Permitir agendar no passado?
- **Q-AGE-04**: Bloquear o mesmo paciente em duas agendas no mesmo horário?
- **Q-AGE-05**: Atendimento aos sábados (o código tem sábado comentado)? Horários diferentes por dia da semana?
- **Q-AGE-06**: Agendamento recorrente para pacientes (ex.: manutenção ortodôntica mensal)?
- **Q-AGE-07**: Lembretes automáticos (WhatsApp/SMS/e-mail) e confirmação pelo paciente entram na primeira versão?

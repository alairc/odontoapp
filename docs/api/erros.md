# Catálogo de erros

Todo `code` de erro da API está aqui (ADR-0002 §3). O front traduz pelo `code`, nunca pelo texto.

## Regras

- `code` estável, em `SCREAMING_SNAKE_CASE`. Um código publicado não muda de sentido; se a regra mudar, cria-se outro.
- O domínio lança `DomainException` com um `ErrorKind`; a borda traduz o tipo em status HTTP.
- Erros de validação trazem **todas** as violações de uma vez em `violations[]`, cada uma com `field`, `code` e `message` (RN-GER-008).
- Mensagens em pt-BR, para o usuário final.

## Tipos (`ErrorKind`) e status HTTP

| `ErrorKind` | HTTP | Quando |
|---|---|---|
| `BusinessRule` | 422 | Uma regra de negócio recusou a operação |
| `NotAllowed` | 403 | Falta permissão (RN-IAM-020) |
| `NotFound` | 404 | Não existe, ou é de outra conta (RN-IAM-001) |
| `Conflict` | 409 | Versão desatualizada, duplicidade, idempotência |
| `PaymentRequired` | 402 | Conta inadimplente (RN-ASS-062) |
| `Unavailable` | 503 | Dependência externa fora do ar |

Não autenticado é 401, respondido pelo framework.

## Formato da resposta

Todo erro da API sai em `application/problem+json` ([RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)), montado pelo `ProblemDetails` (`OdontoApp\Shared\Interfaces\Http`).

```json
{
  "type": "about:blank",
  "title": "Dados inválidos",
  "status": 422,
  "detail": "Há dados inválidos. Corrija os campos indicados.",
  "code": "VALIDATION_FAILED",
  "reasons": [],
  "violations": [
    { "field": "cpf", "code": "CPF_INVALID", "message": "CPF inválido." }
  ],
  "correlation_id": "0193b4c2-7e10-7a3f-9c1d-2e3f4a5b6c7d"
}
```

- `title`: nome do status em pt-BR. `detail`: a mensagem para o usuário.
- `violations` vem sempre, vazio quando o erro não é de campo.
- `reasons` vem sempre, vazio quando não há motivo a detalhar. Cada motivo tem `code`, `message` e campos próprios do motivo, em `snake_case`. Exemplos: `MISSING_PERMISSION`, com `missing_permission` (a chave que falta), e `ACCOUNT_STATUS`, com `status` (a situação da conta). O front usa a chave para explicar a recusa (RN-IAM-020).

```json
{
  "status": 403,
  "detail": "Você não tem permissão para esta ação.",
  "code": "FORBIDDEN",
  "reasons": [
    { "code": "MISSING_PERMISSION", "message": "Falta a permissão “Ver usuários da conta”.", "missing_permission": "users.view" }
  ],
  "violations": []
}
```
- `correlation_id` é o mesmo do cabeçalho `X-Correlation-Id` da resposta. Serve para achar o erro nos logs.
- Erro inesperado (500) nunca mostra a mensagem, o SQL nem o caminho do arquivo.
- Cabeçalhos do erro HTTP são mantidos (`Retry-After` no 429, `Allow` no 405).

## Códigos

### Shared kernel

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `VALIDATION_FAILED` | `BusinessRule` | Há dados inválidos. Corrija os campos indicados. | Agrupa as violações (`Violations`) |
| `VERSION_CONFLICT` | `Conflict` | Este registro foi alterado por outra pessoa. Recarregue e tente de novo. | Versão esperada diferente da atual (`AggregateRoot`) |
| `UUID_INVALID` | `BusinessRule` | Identificador inválido. | `Uuid` |
| `MONEY_OUT_OF_RANGE` | `BusinessRule` | Valor fora do limite permitido. | `Money` |
| `FILE_STORAGE_UNAVAILABLE` | `Unavailable` | O armazenamento de arquivos não respondeu. | `FileStorage`: o S3 falhou ou está fora do ar (ADR-0017) |
| `FILE_NOT_STORED` | `NotFound` | Arquivo não encontrado. | `FileStorage::read` sem objeto na chave (ADR-0017) |
| `DOCUMENT_RENDERER_UNAVAILABLE` | `Unavailable` | Não foi possível gerar o PDF agora. Tente de novo em instantes. | `DocumentRenderer`: o Gotenberg falhou, não respondeu ou não devolveu um PDF (ADR-0008) |
| `CPF_INVALID` | `BusinessRule` | CPF inválido. | `Cpf` |
| `CNPJ_INVALID` | `BusinessRule` | CNPJ inválido. | `Cnpj` |
| `CEP_INVALID` | `BusinessRule` | CEP inválido. | `Cep` |
| `PHONE_INVALID` | `BusinessRule` | Telefone inválido. Informe o DDD e o número. | `Phone` |
| `EMAIL_INVALID` | `BusinessRule` | E-mail inválido. | `Email` |
| `PERSON_NAME_REQUIRED` | `BusinessRule` | Informe o nome. | `PersonName` |
| `PERSON_NAME_TOO_LONG` | `BusinessRule` | O nome pode ter no máximo 150 caracteres. | `PersonName` |
| `PERSON_NAME_INVALID` | `BusinessRule` | O nome só pode ter letras, espaços, apóstrofo, hífen e ponto. | `PersonName` |
| `STATE_INVALID` | `BusinessRule` | UF inválida. | Fora das 27 UFs (`StateCode`). Passou de Clinics para o Shared na entrega 2 (T-062) |
| `TEXT_REQUIRED` | `BusinessRule` | Preencha este campo. | Texto obrigatório em branco (`FreeText`, `MunicipalRegistration`) |
| `TEXT_TOO_LONG` | `BusinessRule` | Use no máximo N caracteres. | Texto acima do limite do campo (`FreeText`) |
| `TEXT_INVALID` | `BusinessRule` | Texto inválido. | Texto que não é UTF-8 válido (`FreeText`). O `FreeText` passou de Clinics para o Shared na fase 3 (T-062) |

### Clinics (PRD-001, PRD-009)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `MUNICIPAL_REGISTRATION_INVALID` | `BusinessRule` | Inscrição municipal inválida: use letras, números, ponto, hífen, barra ou espaço (até 30). | RN-ASS-027 (`MunicipalRegistration`) |
| `CONTRACTOR_TYPE_INVALID` | `BusinessRule` | Escolha pessoa jurídica ou pessoa física. | RN-ASS-025a (`Contractor`) |
| `TIME_ZONE_INVALID` | `BusinessRule` | Fuso horário inválido. | Fuso que não existe (`ClinicProfile`) |
| `CLINIC_DOCUMENT_IN_USE` | `Conflict` | Já existe uma conta com este CNPJ/CPF. | RN-ASS-022: o documento já tem conta. Só o backoffice vê este código; o cadastro pelo site (fase 3) responde com a mensagem genérica da regra |
| `CLINIC_NOT_FOUND` | `NotFound` | Clínica não encontrada. | Clínica inexistente ou de outra conta (RN-IAM-001) |
| `CLINIC_DATA_TITULAR_ONLY` | `NotAllowed` | Só o titular da conta altera os dados da clínica. | `PUT /clinic`, `POST /clinic/logo` ou `DELETE /clinic/logo` por quem não é o titular, com qualquer permissão (RN-IAM-007, D-082) |
| `CLINIC_LOGO_NOT_FOUND` | `NotFound` | A clínica não tem logotipo. | Link, download ou remoção sem logotipo; link de um logotipo já trocado (D-082) |
| `CLINIC_LOGO_REQUIRED` | `BusinessRule` | Escolha uma imagem. | Em `violations[]` (`file`): envio do logotipo sem arquivo |
| `CLINIC_LOGO_EMPTY` | `BusinessRule` | A imagem está vazia. | Em `violations[]` (`file`): arquivo de 0 byte |
| `CLINIC_LOGO_TOO_LARGE` | `BusinessRule` | O logotipo pode ter no máximo 2 MB. | Em `violations[]` (`file`): acima de 2 MB (D-082) |
| `CLINIC_LOGO_TYPE_NOT_ALLOWED` | `BusinessRule` | Envie uma imagem PNG ou JPEG. | Em `violations[]` (`file`): o conteúdo não é PNG nem JPEG, qualquer que seja o nome (D-082) |
| `CLINIC_LOGO_LINK_INVALID` | `NotAllowed` | O link do logotipo expirou ou não é válido. Abra a página de novo. | Download do logotipo com assinatura alterada ou vencida (ADR-0017 §3) |
| `DOCUMENT_PAPER_SIZE_INVALID` | `BusinessRule` | Escolha A5 ou A4. | Em `violations[]` (`paper_size`): formato de impressão que não é A5 nem A4 (RN-PRO-045, D-085) |

Os campos de endereço vêm aninhados em `violations[].field`: `fiscal_address.cep`, `commercial_address.state` etc.

### Patients (PRD-002)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `NAME_TOO_SHORT` | `BusinessRule` | O nome precisa ter pelo menos 5 caracteres. | RN-PAC-001 (`PatientName`) |
| `PATIENT_CPF_DUPLICATED` | `BusinessRule` | Este CPF já é do paciente {nome}. | RN-PAC-003: o CPF já é de outro paciente da clínica; a mensagem diz quem. Vem como violação do campo `cpf` |
| `MOBILE_INVALID` | `BusinessRule` | Informe um celular com DDD e 9 dígitos. | RN-PAC-004: telefone fixo no campo do celular. API pública: campo `titular.mobile` do cadastro (RN-ASS-020) |
| `PRICE_TABLE_INVALID` | `BusinessRule` | Escolha uma tabela de convênio da clínica. | RN-PAC-008: `price_table_id` malformado, inexistente ou de outra clínica |
| `PRICE_TABLE_INACTIVE` | `BusinessRule` | Esta tabela de preço está inativa. Escolha uma tabela ativa. | RN-PAC-008, RN-CAT-014: tabela inativa que o paciente ainda não tinha, campo `price_table_id` |
| `BIRTH_DATE_INVALID` | `BusinessRule` | Data de nascimento inválida. | RN-PAC-006: não é uma data `AAAA-MM-DD` (`BirthDate`) |
| `BIRTH_DATE_IN_FUTURE` | `BusinessRule` | A data de nascimento não pode ser futura. | RN-PAC-006: depois do hoje da clínica (`BirthDate`) |
| `GENDER_INVALID` | `BusinessRule` | Gênero inválido. | RN-PAC-007: fora de `female`, `male`, `other`, `not_informed` |
| `MARITAL_STATUS_INVALID` | `BusinessRule` | Estado civil inválido. | RN-PAC-007: fora de `single`, `married`, `stable_union`, `divorced`, `widowed` |
| `EMAIL_TOO_LONG` | `BusinessRule` | O e-mail pode ter no máximo 150 caracteres. | RN-PAC-010 |
| `REFERENCE_DENTIST_INVALID` | `BusinessRule` | Escolha um profissional da clínica. | RN-PAC-009: não é um profissional ativo da clínica |
| `PATIENT_NOT_FOUND` | `NotFound` | Paciente não encontrado. | Paciente inexistente ou de outra conta (RN-IAM-001) |
| `CURSOR_INVALID` | `BusinessRule` | A página pedida não existe. Recarregue a lista. | Cursor de paginação que o servidor não deu (ADR-0002 §2) |
| `PATIENT_REMOVED` | `Conflict` | Este paciente foi excluído. | Editar ou excluir de novo um paciente excluído (RN-PAC-030, T-150) |
| `PATIENT_HAS_UPCOMING_APPOINTMENTS` | `BusinessRule` | O paciente tem agendamentos futuros. Cancele ou remarque antes de excluir. | RN-PAC-031; um motivo por agendamento em `reasons[]`, com `appointment_id`, `professional_id`, `date`, `start`, `end` (T-173) |
| `PATIENT_HAS_OPEN_INSTALLMENTS` | `BusinessRule` | O paciente tem parcelas em aberto. Receba as parcelas ou cancele o plano antes de excluir. | RN-PAC-031; um motivo por plano em `reasons[]`, com `plan_id` e `plan_number` (T-356). Com agendamentos futuros também, o `code` é o deles, e `reasons[]` traz os dois |

### Scheduling

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PROFESSIONAL_NOT_FOUND` | `NotFound` | Profissional não encontrado. | A agenda pedida não é de um profissional ativo da clínica: colaborador, profissional removido ou usuário de outra clínica (RN-AGE-001, RN-AGE-047, ADR-0004) |
| `TIME_INVALID` | `BusinessRule` | Informe um horário no formato HH:MM. | Horário fora de 00:00 a 23:59 |
| `DATE_INVALID` | `BusinessRule` | Informe uma data válida. | Data que não existe ou fora do formato AAAA-MM-DD |
| `SLOT_DURATION_INVALID` | `BusinessRule` | A duração do horário é de 15, 30 ou 60 minutos. | RN-AGE-002, T-158 |
| `TIME_OFF_SLOT` | `BusinessRule` | O horário cai em múltiplos de {n} minutos. | Início ou fim fora dos limites do slot (RN-AGE-003) |
| `WEEKDAY_INVALID` | `BusinessRule` | Escolha um dia da semana. | Dia fora de 1 (segunda) a 7 (domingo) |
| `WEEKDAY_DUPLICATED` | `BusinessRule` | Este dia já está na grade. | O mesmo dia duas vezes na grade (RN-AGE-006) |
| `WORKING_DAYS_REQUIRED` | `BusinessRule` | Escolha ao menos um dia de atendimento. | Grade sem nenhum dia (RN-AGE-006) |
| `WORKING_DAY_END_BEFORE_START` | `BusinessRule` | O fim do expediente vem depois do início. | RN-AGE-006 |
| `BLOCK_OUTSIDE_WORKING_HOURS` | `BusinessRule` | O bloqueio fica dentro do expediente do dia. | Bloqueio semanal em dia sem atendimento ou fora do horário (RN-AGE-021) |
| `EFFECTIVE_FROM_IN_PAST` | `BusinessRule` | A nova grade vale a partir de hoje ou de uma data futura. | RN-AGE-021: a mudança de grade não afeta o passado |
| `APPOINTMENT_KIND_INVALID` | `BusinessRule` | Escolha atendimento ou compromisso. | Campo `kind` diferente de `treatment` e `commitment` |
| `APPOINTMENT_END_BEFORE_START` | `BusinessRule` | O fim do agendamento vem depois do início. | RN-AGE-003; também barra passar da meia-noite (RN-AGE-005) |
| `PATIENT_REQUIRED` | `BusinessRule` | Escolha o paciente. | Atendimento sem `patient_id` (RN-AGE-011) |
| `PATIENT_NOT_FOUND` | `BusinessRule` | Escolha um paciente ativo da clínica. | Paciente removido, de outra clínica ou desconhecido, no campo `patient_id` (RN-AGE-011, T-165) |
| `OUTSIDE_WORKING_HOURS` | `BusinessRule` | Este horário fica fora do expediente do profissional. | RN-AGE-006; em `reasons[]`, com `date`, `start`, `end` (T-163) |
| `SLOT_BLOCKED` | `BusinessRule` | Este horário está bloqueado na agenda. | RN-AGE-020; um motivo por bloqueio, com o horário dele (T-163); o bloqueio pontual traz também `block_id` e `reason` (T-171) |
| `APPOINTMENT_CONFLICT` | `BusinessRule` | Já existe um agendamento neste horário. | RN-AGE-010; um motivo por agendamento sobreposto, com `appointment_id`. Quem perde a corrida (CA-AGE-003) recebe o código sem motivos |
| `CONFIRMATION_REQUIRED` | `BusinessRule` | Confirme os avisos para continuar. | Avisos pendentes em `reasons[]`; confirme cada um em `confirmations[]` (T-164) |
| `APPOINTMENT_IN_PAST` | — (aviso) | Este horário já passou. Confirme para registrar mesmo assim. | RN-AGE-014, dentro de `CONFIRMATION_REQUIRED` |
| `PATIENT_DOUBLE_BOOKED` | — (aviso) | O paciente já tem atendimento neste horário em outra agenda. | RN-AGE-016, dentro de `CONFIRMATION_REQUIRED`, com o agendamento existente |
| `APPOINTMENT_NOT_FOUND` | `NotFound` | Agendamento não encontrado. | Agendamento desconhecido ou de outra clínica (ADR-0004) |
| `APPOINTMENT_NOT_RESCHEDULABLE` | `BusinessRule` | Agendamento cancelado ou com falta não pode ser remarcado. | RN-AGE-013 |
| `STATUS_INVALID` | `BusinessRule` | Escolha um status válido. | Campo `status` fora de `scheduled`, `confirmed`, `cancelled`, `missed`, `attended` |
| `INVALID_STATUS_TRANSITION` | `BusinessRule` | Esta mudança de status não é permitida. | Fora da tabela da RN-AGE-030, ou desfazer atendimento depois do dia dele (RN-AGE-036); `reasons[]` traz `from` e `to` |
| `APPOINTMENT_NOT_STARTED` | `BusinessRule` | Falta e atendimento só podem ser marcados a partir do horário de início. | RN-AGE-033 |
| `REVERSAL_REASON_REQUIRED` | `BusinessRule` | Informe o motivo para desfazer o atendimento. | Atendido → Confirmado sem motivo, campo `reason` (RN-AGE-036) |
| `REMINDER_NOT_ALLOWED` | `BusinessRule` | O lembrete só vale para agendamentos agendados ou confirmados. | RN-AGE-031 |
| `BLOCK_NOT_FOUND` | `NotFound` | Bloqueio não encontrado. | Bloqueio desconhecido ou de outra clínica (ADR-0004) |
| `BLOCK_HOURS_INCOMPLETE` | `BusinessRule` | Informe o início e o fim do bloqueio, ou nenhum dos dois para o dia inteiro. | RN-AGE-022 |
| `BLOCK_END_BEFORE_START` | `BusinessRule` | O fim do bloqueio vem depois do início. | RN-AGE-022 |
| `BLOCK_DATES_INVERTED` | `BusinessRule` | A data final vem depois da inicial. | RN-AGE-022 |
| `BLOCK_TOO_LONG` | `BusinessRule` | Um bloqueio dura no máximo 366 dias. | T-171 |
| `BLOCK_IN_PAST` | `BusinessRule` | O bloqueio começa hoje ou numa data futura. | T-171 |
| `HOLIDAY_BLOCKED` | `BusinessRule` | A agenda está fechada neste feriado. | RN-AGE-040; um motivo por feriado da clínica que fecha o dia, com `holiday_id`, `date` e `name` (T-174) |
| `HOLIDAY_NOT_FOUND` | `NotFound` | Feriado não encontrado. | Feriado desconhecido ou de outra clínica (ADR-0004) |
| `HOLIDAY_DATES_INVERTED` | `BusinessRule` | A data final vem depois da inicial. | RN-AGE-040 |
| `HOLIDAY_TOO_LONG` | `BusinessRule` | Um feriado dura no máximo 366 dias. | T-174 |
| `HOLIDAY_IN_PAST` | `BusinessRule` | O feriado começa hoje ou numa data futura. | T-174 |
| `PERIOD_INVERTED` | `BusinessRule` | A data final vem depois da inicial. | Consulta por período (T-175) |
| `PERIOD_TOO_LONG` | `BusinessRule` | Consulte no máximo 366 dias de cada vez. | Consulta por período (T-175) |
| `REPEAT_INTERVAL_INVALID` | `BusinessRule` | Escolha toda semana, a cada 2 ou 4 semanas, ou todo mês. | `repeat.every` do atendimento fora de `week`, `2_weeks`, `4_weeks`, `month` (RN-AGE-017) |
| `REPEAT_TIMES_INVALID` | `BusinessRule` | Repita de 2 a 12 vezes, contando a primeira. | `repeat.times` (RN-AGE-017, D-048) |
| `REPEAT_UNTIL_NOT_AFTER_DATE` | `BusinessRule` | O último dia vem depois da data do compromisso. | `repeat.until` do compromisso (RN-AGE-012) |
| `REPEAT_UNTIL_TOO_FAR` | `BusinessRule` | Repita por no máximo um ano. | `repeat.until` mais de 365 dias depois da data (T-176) |
| `DATE_NOT_IN_MONTH` | — (motivo) | Este mês não tem o dia {n}. | Data pulada da repetição mensal, com `month` (RN-AGE-017, T-177) |
| `TIME_OFF_SLOT` | — (motivo) | Este horário não cai nos horários da grade deste dia. | Data pulada da repetição, quando a grade daquele dia tem outro slot (T-177) |
| `AGENDA_PERIOD_TOO_LONG` | `BusinessRule` | Veja no máximo 31 dias da agenda de cada vez. | `GET agendas/{professional}/days` (T-179) |
| `PROFESSIONALS_REQUIRED` | `BusinessRule` | Escolha ao menos um profissional. | Visão lado a lado sem profissional (RN-AGE-046) |
| `PROFESSIONALS_TOO_MANY` | `BusinessRule` | Escolha no máximo 10 profissionais. | Visão lado a lado (T-179) |
| `AGENDA_SEARCH_LENGTH` | `BusinessRule` | Busque com 3 a 100 caracteres. | `q` da busca na agenda, depois de juntar os espaços (RN-AGE-045, T-181) |
| `AGENDA_VIEW_INVALID` | `BusinessRule` | Escolha semana, dia ou lado a lado. | `view` das preferências da agenda fora de `week`, `day`, `side_by_side` (T-182) |
| `WAITLIST_SHIFT_INVALID` | `BusinessRule` | Escolha qualquer horário, manhã ou tarde. | `shift` do pedido fora de `any`, `morning`, `afternoon` (RN-AGE-050) |
| `WAITLIST_UNTIL_IN_PAST` | `BusinessRule` | A data limite é hoje ou uma data futura. | `until` do pedido (RN-AGE-050) |
| `WAITLIST_REQUEST_NOT_FOUND` | `NotFound` | Pedido da lista de espera não encontrado. | Pedido inexistente ou de outra clínica: 404 nas rotas `waitlist/{waitlistRequest}`; no agendamento, violação em `waitlist_request_id` (T-185) |
| `WAITLIST_REQUEST_CLOSED` | `BusinessRule` | Este pedido já saiu da lista de espera. | Editar, encerrar ou encaixar um pedido encaixado, encerrado ou vencido (RN-AGE-052) |
| `WAITLIST_PATIENT_MISMATCH` | `BusinessRule` | O pedido da lista de espera é de outro paciente. | Agendamento com `waitlist_request_id` de outro paciente (T-185) |
| `SERIES_WITHOUT_FREE_DATE` | `BusinessRule` | Nenhuma das datas está livre. | Repetição sem nenhuma data livre; `reasons[]` traz o motivo de cada data pulada (T-178) |

Os campos do endereço e do responsável vêm aninhados em `violations[].field`: `address.cep`, `guardian.cpf` etc.

### ClinicalRecords (PRD-004)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PATIENT_NOT_FOUND` | `NotFound` | Paciente não encontrado. | O prontuário pedido não é de um paciente ativo da clínica: removido ou de outra clínica (ADR-0004) |
| `CLINICAL_NOTE_NOT_FOUND` | `NotFound` | Evolução não encontrada. | Evolução ou adendo que não existe ou é de outra clínica |
| `DATE_INVALID` | `BusinessRule` | Informe uma data válida. | Data do atendimento ausente, que não existe ou fora do formato AAAA-MM-DD, campo `date` |
| `CLINICAL_NOTE_DATE_IN_FUTURE` | `BusinessRule` | A data do atendimento não pode ser futura. | RN-PRO-001, campo `date` |
| `CLINICAL_TEXT_REQUIRED` | `BusinessRule` | Escreva o texto da evolução. | RN-PRO-001, campo `text` |
| `CLINICAL_TEXT_TOO_LONG` | `BusinessRule` | O texto pode ter no máximo 5.000 caracteres. | RN-PRO-002, campo `text` |
| `REASON_REQUIRED` | `BusinessRule` | Informe o motivo. | Correção ou anulação sem motivo, campo `reason` (RN-PRO-004, RN-PRO-005, RN-PRO-023) |
| `REASON_TOO_LONG` | `BusinessRule` | O motivo pode ter no máximo 500 caracteres. | Campo `reason` |
| `CLINICAL_NOTE_PROFESSIONAL_REQUIRED` | `NotAllowed` | Só profissionais registram evoluções. Registre um adendo numa evolução. | Quem não é Profissional tenta registrar evolução (RN-PRO-001, D-073) |
| `CLINICAL_NOTE_EDIT_NOT_ALLOWED` | `NotAllowed` | Só quem registrou pode corrigir. Registre um adendo. | Corrigir evolução ou adendo de outro autor (RN-PRO-004, CA-PRO-006) |
| `CLINICAL_NOTE_LOCKED` | `BusinessRule` | Passaram 24 horas do registro: não dá mais para corrigir. Registre um adendo. | Correção depois de 24 h do registro (RN-PRO-004, RN-PRO-007, CA-PRO-006) |
| `CLINICAL_NOTE_ANNUL_NOT_ALLOWED` | `NotAllowed` | Só quem registrou ou o titular da conta pode anular. | RN-PRO-005 |
| `CLINICAL_NOTE_ANNULLED` | `BusinessRule` | Esta evolução foi anulada. | Corrigir, anular de novo ou pôr adendo em registro anulado (RN-PRO-005) |
| `CLINICAL_NOTE_IS_ADDENDUM` | `BusinessRule` | O adendo vai na evolução, não em outro adendo. | RN-PRO-007 |
| `CLINICAL_NOTE_APPOINTMENT_INVALID` | `BusinessRule` | Escolha um agendamento do paciente no dia do atendimento. | Agendamento de outro dia, de outro paciente, cancelado, com falta ou inexistente, campo `appointment_id` (RN-PRO-006) |
| `TEMPLATE_CATEGORY_NOT_FOUND` | `NotFound` | Categoria de modelos não encontrada. | Categoria que não existe ou é de outra clínica |
| `TEMPLATE_TEXT_REQUIRED` | `BusinessRule` | Preencha o texto. | Nome da categoria (`name`) ou frase (`phrases.N`) vazios (RN-PRO-003) |
| `TEMPLATE_TEXT_TOO_LONG` | `BusinessRule` | O texto pode ter no máximo N caracteres. | Nome com mais de 100 ou frase com mais de 250 caracteres (RN-PRO-003, T-196) |
| `TEMPLATE_CATEGORY_DUPLICATED` | `BusinessRule` | Já existe uma categoria com este nome. | Nome igual ao de outra categoria da clínica, sem diferenciar maiúsculas e acentos, campo `name` (RN-PRO-003) |
| `EXAM_GROUP_NOT_FOUND` | `NotFound` | Grupo de exames não encontrado. | Grupo que não existe ou é de outra clínica (RN-PRO-020) |
| `CATALOG_EXAM_NOT_FOUND` | `NotFound` | Exame não encontrado. | Exame que não existe ou é de outro grupo (RN-PRO-020). Numa solicitação nova vem como violação, "Exame não encontrado no catálogo.", campo `exam_ids.N` |
| `CATALOG_NAME_REQUIRED` | `BusinessRule` | Informe o nome. | Nome do grupo ou do exame vazio, campo `name` (RN-PRO-020) |
| `CATALOG_NAME_TOO_SHORT` | `BusinessRule` | O nome precisa ter pelo menos 5 caracteres. | Nome do exame com menos de 5 caracteres, campo `name` (RN-PRO-020) |
| `CATALOG_NAME_TOO_LONG` | `BusinessRule` | O nome pode ter no máximo N caracteres. | Grupo com mais de 100 ou exame com mais de 200 caracteres, campo `name` (RN-PRO-020) |
| `EXAM_GROUP_DUPLICATED` | `BusinessRule` | Já existe um grupo com este nome. | Nome igual ao de outro grupo da clínica, sem diferenciar maiúsculas e acentos, campo `name` (RN-PRO-020) |
| `CATALOG_EXAM_DUPLICATED` | `BusinessRule` | Já existe um exame com este nome neste grupo. | Nome igual ao de outro exame do grupo, sem diferenciar maiúsculas e acentos, campo `name` (RN-PRO-020, T-208) |
| `EXAM_GROUP_EXAMS_LIMIT` | `BusinessRule` | Um grupo pode ter no máximo 200 exames. | T-208 |
| `EXAM_GROUP_NOT_EMPTY` | `BusinessRule` | Só é possível remover um grupo sem exames. Inative os exames que não usa mais. | Remover grupo com exames, ativos ou inativos (D-082) |
| `EXAM_REQUEST_NOT_FOUND` | `NotFound` | Solicitação de exames não encontrada. | Solicitação que não existe, é de outra clínica, foi excluída ou é de paciente removido (RN-PRO-021, D-082) |
| `EXAM_REQUEST_DATE_IN_FUTURE` | `BusinessRule` | A data da solicitação não pode ser futura. | RN-PRO-021, D-082, campo `date` |
| `EXAM_REQUESTER_REQUIRED` | `BusinessRule` | Escolha o profissional solicitante. | Solicitação sem `requester_id` feita por quem não é profissional (D-074), campo `requester_id` |
| `EXAM_REQUESTER_INVALID` | `BusinessRule` | O solicitante precisa ser um profissional da clínica. | `requester_id` que não é profissional ativo da clínica (D-074) |
| `EXAM_REQUEST_EXAMS_REQUIRED` | `BusinessRule` | Marque pelo menos um exame. | Solicitação sem exame (RN-PRO-021), campo `exam_ids` |
| `EXAM_REQUEST_EXAMS_LIMIT` | `BusinessRule` | Uma solicitação pode ter no máximo 50 exames. | T-209, campo `exam_ids` |
| `EXAM_REQUEST_EXAM_REPEATED` | `BusinessRule` | Cada exame entra uma vez só na solicitação. | O mesmo exame duas vezes, campo `exam_ids` |
| `CATALOG_EXAM_INACTIVE` | `BusinessRule` | O exame "[nome]" está inativo no catálogo. | Exame inativo marcado numa solicitação nova (RN-PRO-020), campo `exam_ids.N` |
| `EXAM_REQUEST_NOTE_TOO_LONG` | `BusinessRule` | A observação pode ter no máximo 1.000 caracteres. | T-209, campo `note` |
| `EXAM_REQUEST_HAS_RESULTS` | `BusinessRule` | A solicitação já tem resultado: anule-a, informando o motivo. | Excluir solicitação com resultado (RN-PRO-023) |
| `EXAM_REQUEST_WITHOUT_RESULTS` | `BusinessRule` | A solicitação não tem resultado: exclua-a. | Anular solicitação sem resultado (D-082) |
| `EXAM_REQUEST_ANNULLED` | `BusinessRule` | Esta solicitação foi anulada. | Excluir ou anular de novo uma solicitação anulada (RN-PRO-023); remover arquivo dela (T-210); imprimir (RN-PRO-022). Ao enviar arquivo: "Esta solicitação foi anulada: não recebe arquivos." (D-082) |
| `EXAM_FILE_NOT_FOUND` | `NotFound` | Arquivo não encontrado. | Arquivo que não existe, é de outra clínica ou foi removido (RN-PRO-033) |
| `EXAM_FILE_REQUIRED` | `BusinessRule` | Escolha um arquivo. | Envio sem o campo `file` (violação em `file`) |
| `EXAM_FILE_EMPTY` | `BusinessRule` | O arquivo está vazio. | Arquivo de 0 byte (violação em `file`) |
| `EXAM_FILE_TOO_LARGE` | `BusinessRule` | O arquivo pode ter no máximo 50 MB. | RN-PRO-031 (violação em `file`). Acima de 51 MB o PHP recusa antes: `VALIDATION_FAILED` genérico (T-210) |
| `EXAM_FILE_TYPE_NOT_ALLOWED` | `BusinessRule` | Envie JPEG, PNG, HEIC, PDF ou DICOM. | Conteúdo de outro tipo, qualquer que seja o nome (RN-PRO-031, violação em `file`) |
| `EXAM_FILE_LINK_INVALID` | `NotAllowed` | O link do arquivo expirou ou não é válido. Abra o arquivo de novo. | Download com assinatura alterada, de outro arquivo ou vencida (RN-PRO-030, CA-PRO-003) |
| `PLAN_LIMIT_REACHED` | `BusinessRule` | O armazenamento de exames da clínica chegou ao limite de [N] GB. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano. | Envio que passaria a cota de exames da clínica (RN-PRO-034, RN-ASS-009, D-082). `reasons[0]` traz `limit = exam_storage` e `limit_bytes` |
| `PLAN_LIMIT_REACHED` | `BusinessRule` | O plano da clínica permite [N] dentistas e [N] usuários, e não há vaga. Para abrir vaga, remova um usuário ou cancele um convite. O titular da conta também pode pedir a troca de plano. | Convidar, reenviar convite vencido, reativar ou mudar para Profissional sem vaga no plano (RN-ASS-007, RN-ASS-008). A mensagem cita só o limite cheio; `reasons[]` traz um item por limite, com `limit` (`professionals` ou `users`), `max` e `used` |
| `TEMPLATE_PHRASES_LIMIT` | `BusinessRule` | Uma categoria pode ter no máximo 200 frases. | RN-PRO-003, T-196 |
| `ANAMNESIS_NOT_FOUND` | `NotFound` | Anamnese não encontrada. | Versão que não existe, de outra clínica ou de paciente removido |
| `ANAMNESIS_QUESTIONNAIRE_NOT_FOUND` | `NotFound` | Questionário de anamnese não encontrado. | Versão do questionário que não existe (RN-PRO-010) |
| `ANAMNESIS_ANSWER_UNKNOWN` | `BusinessRule` | Esta pergunta não existe no questionário. | Chave desconhecida em `answers.<chave>` (RN-PRO-010) |
| `ANAMNESIS_ANSWER_INVALID` | `BusinessRule` | Resposta fora das opções desta pergunta. | Valor fora das opções ou de tipo errado, campo `answers.<chave>` (RN-PRO-010) |
| `ANAMNESIS_ANSWER_TOO_LONG` | `BusinessRule` | A resposta pode ter no máximo N caracteres. | Texto com mais de 500 ou detalhe ("Qual?") com mais de 200 caracteres (RN-PRO-010, T-199) |
| `ANAMNESIS_DECLARATION_REQUIRED` | `BusinessRule` | Marque a declaração de que as informações são verdadeiras. | Campo `declared` sem a declaração do paciente (RN-PRO-015, D-081) |
| `ANAMNESIS_PROFESSIONAL_REQUIRED` | `NotAllowed` | Só profissionais revisam a anamnese enviada pelo paciente. | RN-PRO-014, D-081 |
| `ANAMNESIS_REVIEW_NOT_NEEDED` | `BusinessRule` | Esta versão não precisa de revisão: foi preenchida na clínica ou já foi revisada. | RN-PRO-014 |
| `ANAMNESIS_LINK_EXPIRED` | `NotFound` | Este link expirou. | Link de anamnese malformado, desconhecido, vencido, usado, revogado ou de paciente removido: a resposta é sempre a mesma (RN-PRO-017, D-081, CA-PRO-002) |
| `ANAMNESIS_LINK_NOT_FOUND` | `NotFound` | Link de anamnese não encontrado. | Revogar link que não existe ou é de outra clínica |
| `ANAMNESIS_LINK_NOT_OPEN` | `BusinessRule` | Este link já foi usado ou revogado. | Revogar link usado ou já revogado (RN-PRO-016) |
| `ANAMNESIS_LINK_EMAIL_MISSING` | `BusinessRule` | O paciente não tem e-mail no cadastro. Copie o link ou envie pelo WhatsApp. | `send_email` sem e-mail no cadastro (RN-PRO-018, D-081) |
| `CERTIFICATE_NOT_FOUND` | `NotFound` | Atestado não encontrado. | Atestado que não existe, de outra clínica, rascunho excluído ou de paciente removido |
| `CERTIFICATE_PROFESSIONAL_REQUIRED` | `BusinessRule` | Escolha o profissional do atestado. | Rascunho sem `professional_id` feito por quem não é profissional (RN-PRO-046), campo `professional_id` |
| `CERTIFICATE_PROFESSIONAL_INVALID` | `BusinessRule` | O atestado precisa ser de um profissional da clínica. | `professional_id` de colaborador, removido ou de outra clínica (RN-PRO-046) |
| `CERTIFICATE_DATE_IN_FUTURE` | `BusinessRule` | A data do atendimento não pode ser futura. | RN-PRO-043, campo `date` |
| `CERTIFICATE_PERIOD_INCOMPLETE` | `BusinessRule` | Informe o início e o fim do horário, ou deixe os dois em branco. | RN-PRO-043, campo do horário que faltou (`start_time` ou `end_time`) |
| `CERTIFICATE_PERIOD_INVALID` | `BusinessRule` | O fim do horário precisa ser depois do início. | RN-PRO-043, campo `end_time` |
| `CERTIFICATE_LEAVE_DAYS_INVALID` | `BusinessRule` | Os dias de afastamento vão de 0 a 90. | RN-PRO-043, campo `leave_days` |
| `CERTIFICATE_PURPOSE_INVALID` | `BusinessRule` | Escolha a finalidade do atestado. | `purpose` fora de `work`, `school` e `other` (RN-PRO-043) |
| `CERTIFICATE_OTHER_PURPOSE_REQUIRED` | `BusinessRule` | Escreva a finalidade do atestado. | `purpose` = `other` sem texto, campo `other_purpose` |
| `CERTIFICATE_OTHER_PURPOSE_TOO_LONG` | `BusinessRule` | A finalidade pode ter no máximo 100 caracteres. | RN-PRO-043, campo `other_purpose` |
| `CERTIFICATE_CID_INVALID` | `BusinessRule` | Informe o CID com uma letra e dois números, como K08 ou K08.1. | CID fora do formato (RN-PRO-043), campo `cid` |
| `CERTIFICATE_CID_CONSENT_REQUIRED` | `BusinessRule` | Marque que o paciente autorizou a inclusão do CID. | CID sem `cid_consent` (RN-PRO-043, D-085), campo `cid_consent` |
| `CERTIFICATE_NOT_DRAFT` | `BusinessRule` | Atestado emitido não se altera: anule-o e emita outro. | Alterar, excluir ou emitir de novo um atestado emitido (RN-PRO-046) |
| `CERTIFICATE_NOT_ISSUED` | `BusinessRule` | O atestado ainda é rascunho: exclua-o. | Anular um rascunho (RN-PRO-046). Ao imprimir: "O atestado ainda é rascunho: emita-o para imprimir." |
| `CERTIFICATE_ANNULLED` | `BusinessRule` | Este atestado já foi anulado. | Anular de novo (RN-PRO-046). Ao imprimir: "Este atestado foi anulado e não se imprime." |
| `CERTIFICATE_ISSUE_NOT_ALLOWED` | `NotAllowed` | Só o profissional do atestado pode emiti-lo. | Emitir atestado de outro profissional (RN-PRO-046, D-085) |
| `CERTIFICATE_ANNUL_NOT_ALLOWED` | `NotAllowed` | Só o profissional do atestado ou o titular da conta pode anular. | RN-PRO-046, D-085 |
| `PROFESSIONAL_LICENSE_REQUIRED` | `BusinessRule` | Cadastre o CRO/UF do profissional para emitir o documento. | Emitir sem CRO/UF do profissional (CA-PRO-005, RN-PRO-044). Imprimir solicitação de exame cujo solicitante está sem CRO/UF, ou removido (RN-PRO-022): "Cadastre o CRO/UF do profissional solicitante para imprimir a solicitação." |
| `PRESCRIPTION_TEMPLATE_NOT_FOUND` | `NotFound` | Modelo de receita não encontrado. | Modelo que não existe, de outra clínica ou já apagado (RN-PRO-040) |
| `PRESCRIPTION_TEMPLATE_DUPLICATED` | `BusinessRule` | Já existe um modelo de receita com este nome. | Nome igual ao de outro modelo da clínica, sem diferenciar maiúsculas e acentos (RN-PRO-040), campo `name` |
| `PRESCRIPTION_USE_INVALID` | `BusinessRule` | Escolha uso interno ou externo. | `use` fora de `internal` e `external` (RN-PRO-040), campo `use`; no item da receita, campo `items.{n}.use` (RN-PRO-042) |
| `PRESCRIPTION_TEXT_REQUIRED` | `BusinessRule` | Informe o nome. | Nome do modelo em branco (RN-PRO-040), campo `name`. No item da receita: "Informe o medicamento.", campo `items.{n}.medication` (RN-PRO-042) |
| `PRESCRIPTION_TEXT_TOO_SHORT` | `BusinessRule` | O nome precisa ter pelo menos 5 caracteres. | RN-PRO-040, campo `name` |
| `PRESCRIPTION_TEXT_TOO_LONG` | `BusinessRule` | O texto pode ter no máximo N caracteres. | Nome acima de 150; concentração ou apresentação acima de 250; posologia ou descrição acima de 1.000 (RN-PRO-040, D-085). Na receita: medicamento acima de 150, concentração ou apresentação acima de 250, posologia acima de 1.000 (campos `items.{n}.…`) e orientações gerais acima de 2.000 (`guidance`) (RN-PRO-042) |
| `PRESCRIPTION_NOT_FOUND` | `NotFound` | Receita não encontrada. | Receita que não existe, de outra clínica, excluída ou de paciente removido (RN-PRO-046) |
| `PRESCRIPTION_ITEMS_REQUIRED` | `BusinessRule` | Inclua pelo menos um item na receita. | Receita sem itens (RN-PRO-042), campo `items` |
| `PRESCRIPTION_ITEMS_LIMIT` | `BusinessRule` | Uma receita pode ter no máximo 30 itens. | RN-PRO-042, campo `items` |
| `PRESCRIPTION_PROFESSIONAL_REQUIRED` | `BusinessRule` | Escolha o profissional da receita. | Quem não é profissional cria a receita sem escolher o profissional (RN-PRO-046), campo `professional_id` |
| `PRESCRIPTION_PROFESSIONAL_INVALID` | `BusinessRule` | A receita precisa ser de um profissional da clínica. | `professional_id` de quem não é profissional ativo da clínica (RN-PRO-046) |
| `PRESCRIPTION_NOT_DRAFT` | `BusinessRule` | Receita emitida não se altera: anule-a e emita outra. | Alterar, excluir ou emitir de novo uma receita emitida (RN-PRO-046) |
| `PRESCRIPTION_NOT_ISSUED` | `BusinessRule` | A receita ainda é rascunho: exclua-a. | Anular um rascunho (RN-PRO-046). Ao imprimir: "A receita ainda é rascunho: emita-a para imprimir." |
| `PRESCRIPTION_ANNULLED` | `BusinessRule` | Esta receita já foi anulada. | Anular de novo (RN-PRO-046). Ao imprimir: "Esta receita foi anulada e não se imprime." |
| `PRESCRIPTION_ISSUE_NOT_ALLOWED` | `NotAllowed` | Só o profissional da receita pode emiti-la. | Emitir receita de outro profissional (RN-PRO-046, D-085) |
| `PRESCRIPTION_ANNUL_NOT_ALLOWED` | `NotAllowed` | Só o profissional da receita ou o titular da conta pode anular. | RN-PRO-046, D-085 |

### Catalog (PRD-005)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PROCEDURE_GROUP_NOT_FOUND` | `NotFound` | Grupo de procedimentos não encontrado. | Grupo que não existe ou é de outra clínica (RN-CAT-001). No procedimento vem como violação, campo `group_id` |
| `PROCEDURE_GROUP_REQUIRED` | `BusinessRule` | Escolha o grupo. | Procedimento sem grupo, campo `group_id` (RN-CAT-002) |
| `PROCEDURE_GROUP_DUPLICATED` | `BusinessRule` | Já existe um grupo com este nome. | Nome igual ao de outro grupo da clínica, sem diferenciar maiúsculas e acentos, campo `name` (RN-CAT-001) |
| `PROCEDURE_GROUP_NOT_EMPTY` | `BusinessRule` | Só é possível excluir um grupo sem procedimentos. Mova ou exclua os procedimentos dele, inclusive os inativos. | Excluir grupo com procedimentos, ativos ou inativos; os excluídos não contam (RN-CAT-017, CA-CAT-006) |
| `PROCEDURE_NOT_FOUND` | `NotFound` | Procedimento não encontrado. | Procedimento que não existe, foi excluído ou é de outra clínica (RN-CAT-016) |
| `PROCEDURE_NAME_TAKEN` | `BusinessRule` | Já existe um procedimento com este nome. | Nome igual ao de outro procedimento não excluído da clínica, sem diferenciar maiúsculas e acentos, campo `name` (RN-CAT-002) |
| `PROCEDURE_CODE_TAKEN` | `BusinessRule` | Já existe um procedimento com este código. | Código igual ao de outro procedimento não excluído da clínica, sem diferenciar maiúsculas, campo `code` (RN-CAT-002) |
| `PROCEDURE_CODE_TOO_LONG` | `BusinessRule` | O código pode ter no máximo 20 caracteres. | Campo `code` (RN-CAT-002) |
| `TUSS_CODE_INVALID` | `BusinessRule` | O código TUSS tem só números, até 10 dígitos. | Campo `tuss_code` (RN-CAT-002, D-048) |
| `PRICE_TABLE_NOT_FOUND` | `NotFound` | Tabela de preço não encontrada. | Tabela que não existe ou é de outra clínica (RN-CAT-013) |
| `PRICE_TABLE_DUPLICATED` | `BusinessRule` | Já existe uma tabela de preço com este nome. | Nome igual ao de outra tabela da clínica, sem diferenciar maiúsculas e acentos, campo `name` (RN-CAT-013) |
| `PRICE_TABLE_IN_USE` | `BusinessRule` | Esta tabela é usada por pacientes. Inative-a em vez de excluir. | Excluir tabela que algum paciente tem, mesmo excluído (RN-CAT-014, CA-CAT-007) |
| `PRICE_TABLE_PROTECTED` | `BusinessRule` | A tabela Particular não pode ser inativada nem excluída. Ela pode ser renomeada. | RN-CAT-013, CA-CAT-001 |
| `PRICE_INVALID` | `BusinessRule` | O preço vai de R$ 0,00 a R$ 9.999.999,99. | Preço negativo ou acima do limite, campo `price_cents` ou `items.N.after_cents` (RN-CAT-004) |
| `ADJUSTMENT_PERCENT_INVALID` | `BusinessRule` | Informe um percentual de −50% a +100%, com até duas casas decimais. | Campo `percent` do reajuste (RN-CAT-018) |
| `ADJUSTMENT_EMPTY` | `BusinessRule` | Nenhum procedimento com preço nesta tabela para reajustar. | Prévia sem procedimento com preço na seleção; na confirmação, `items` vazio (RN-CAT-018) |
| `ADJUSTMENT_TOO_MANY_ITEMS` | `BusinessRule` | Um reajuste pode ter no máximo 2.000 procedimentos. | Campo `items` (T-262) |
| `ADJUSTMENT_ITEM_DUPLICATED` | `BusinessRule` | Este procedimento aparece mais de uma vez no reajuste. | Campo `items.N.procedure_id` (RN-CAT-018) |
| `ADJUSTMENT_STALE` | `Conflict` | Algum preço mudou desde a prévia. Gere uma nova prévia. | Na confirmação, o preço de uma linha não é mais o da prévia, ou o procedimento perdeu o preço ou foi excluído; nada é gravado (RN-CAT-018) |
| `CATALOG_NAME_REQUIRED`, `CATALOG_NAME_TOO_SHORT`, `CATALOG_NAME_TOO_LONG` | `BusinessRule` | Os mesmos do prontuário, com os limites do Catalog | Grupo e tabela de 3 a 100 caracteres; procedimento de 5 a 150, campo `name` (RN-CAT-001, 002, 013) |

### TreatmentPlans (PRD-006)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PLAN_NOT_FOUND` | `NotFound` | Plano não encontrado. | Plano que não existe, de outra clínica, descartado ou de paciente removido (RN-PLA-001, RN-PLA-040) |
| `PLAN_NOT_DRAFT` | `BusinessRule` | Este orçamento já foi aprovado, recusado ou descartado e não muda mais por aqui. | Alterar, aprovar, recusar ou descartar plano que não é rascunho (RN-PLA-020, RN-PLA-021, RN-PLA-024) |
| `PLAN_ITEMS_REQUIRED` | `BusinessRule` | Inclua ao menos um procedimento para aprovar o plano. | Aprovar plano sem itens (RN-PLA-004), campo `items` |
| `PLAN_RESPONSIBLE_REQUIRED` | `BusinessRule` | Escolha o profissional responsável pelo plano. | Quem não é profissional cria plano sem escolher o responsável (RN-PLA-002), campo `responsible_id` |
| `PLAN_RESPONSIBLE_INVALID` | `BusinessRule` | O responsável precisa ser um profissional ativo da clínica. | `responsible_id` de quem não é profissional ativo (RN-PLA-001) |
| `PLAN_PRICE_TABLE_REQUIRED` | `BusinessRule` | Escolha a tabela de preço do plano. | Clínica sem tabela Particular e plano sem tabela (RN-PLA-003), campo `price_table_id` |
| `PLAN_PRICE_TABLE_INVALID` | `BusinessRule` | Escolha uma tabela de preço ativa da clínica. | Tabela inativa, de outra clínica ou inexistente; o rascunho mantém a sua, mesmo inativada depois (RN-PLA-003, RN-PLA-015) |
| `PLAN_DATE_INVALID` | `BusinessRule` | Data inválida. | Campo `plan_date` fora de `AAAA-MM-DD` (RN-PLA-004) |
| `PLAN_VALIDITY_INVALID` | `BusinessRule` | A validade vai de 1 a 365 dias. | Campo `validity_days` (RN-PLA-022, T-272) |
| `PLAN_ITEMS_LIMIT` | `BusinessRule` | Um plano pode ter no máximo 100 itens. | Campo `items` (T-272) |
| `PLAN_ITEM_PROCEDURE_REQUIRED` | `BusinessRule` | Escolha o procedimento. | Item novo sem `procedure_id` (RN-PLA-010), campo `items.N.procedure_id` |
| `PLAN_ITEM_PROCEDURE_INVALID` | `BusinessRule` | Este procedimento não está ativo ou não tem preço na tabela do plano. | Item novo de procedimento inativo, excluído, sem preço na tabela ou de outra clínica (RN-PLA-003, RN-CAT-015) |
| `PLAN_ITEM_NOT_FOUND` | `BusinessRule` | Este item não está mais no plano. Recarregue a página. | `items.N.id` que não é item do plano (T-271) |
| `PLAN_ITEM_REPEATED` | `BusinessRule` | Este item aparece duas vezes no plano. | O mesmo `items.N.id` duas vezes (T-271) |
| `PLAN_ITEM_QUANTITY_INVALID` | `BusinessRule` | A quantidade vai de 1 a 99. | Campo `items.N.quantity` (RN-PLA-011) |
| `PLAN_ITEM_PRICE_INVALID` | `BusinessRule` | O valor vai de R$ 0,00 a R$ 9.999.999,99. | Campo `items.N.unit_price_cents` (RN-PLA-011) |
| `TOOTH_INVALID` | `BusinessRule` | Dente, região ou face inválidos. | Dente fora da numeração FDI, região desconhecida, dentes e região juntos, face inválida ou sem dente; campos `items.N.teeth`, `items.N.region` e `items.N.faces` (RN-PLA-013, CA-PLA-004, T-270) |
| `DISCOUNT_INVALID` | `BusinessRule` | Escolha o desconto em R$ ou em %. / O desconto vai de 0% a 100%. | Campos `discount.kind` e `discount.value` (RN-PLA-012) |
| `DISCOUNT_EXCEEDS_SUBTOTAL` | `BusinessRule` | O desconto não pode ser maior que a soma dos itens. | Campo `discount.value` (RN-PLA-012) |

Plano aprovado: execução, conclusão, cancelamento e aditivo (TP-4). As violações de campo saem com `code` `VALIDATION_FAILED`, todas de uma vez.

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PLAN_NOT_APPROVED` | `BusinessRule` | Só um plano aprovado tem execução, aditivo e cancelamento. | Executar, encerrar, cancelar ou aditar plano em rascunho, recusado ou cancelado (RN-PLA-014, RN-PLA-027, RN-PLA-033, RN-PLA-040) |
| `PLAN_APPROVED_CANNOT_BE_DELETED` | `BusinessRule` | Plano aprovado não é excluído: cancele-o informando o motivo. | `DELETE` de plano aprovado ou concluído (RN-PLA-040, CA-PLA-003) |
| `PLAN_ITEM_NOT_FOUND` | `NotFound` | Item não encontrado no plano. | `{item}` da rota de execução que não é item do plano (RN-PLA-014). No corpo do aditivo, o mesmo código sai como violação de `items.N.id` |
| `ITEM_CANCELLED` | `Conflict` | Este item foi cancelado e não tem mais execução. | Executar unidade de item cancelado (RN-PLA-014) |
| `ITEM_ALREADY_DONE` | `Conflict` | Todas as unidades deste item já foram realizadas. | Executar além da quantidade (RN-PLA-014) |
| `EXECUTION_NOT_FOUND` | `NotFound` | Execução não encontrada. | Desfazer execução que não é deste plano (RN-PLA-014) |
| `EXECUTION_ALREADY_UNDONE` | `Conflict` | Esta execução já foi desfeita. | Desfazer duas vezes (RN-PLA-014) |
| `EXECUTION_DATE_IN_FUTURE` | `BusinessRule` | A data da execução não pode ser futura. | Campo `performed_on` (RN-PLA-014). Data mal formada: `DATE_INVALID` |
| `EXECUTION_PROFESSIONAL_REQUIRED` | `BusinessRule` | Escolha o profissional que realizou. | Quem não é profissional executa sem `professional_id` (RN-PLA-014) |
| `EXECUTION_PROFESSIONAL_INVALID` | `BusinessRule` | Escolha um profissional ativo da clínica. | `professional_id` de quem não é profissional ativo (RN-PLA-014) |
| `PLAN_ALREADY_CONCLUDED` | `Conflict` | Este plano já está concluído. | Encerrar plano concluído (RN-PLA-027) |
| `REASON_REQUIRED` | `BusinessRule` | Informe o motivo. | Campos `reason` do encerramento e do cancelamento, e `retention_reason` com valor retido (RN-PLA-027, RN-PLA-040, CA-PLA-005). Mais de 500 caracteres: `TEXT_TOO_LONG` |
| `PLAN_ACCOUNT_PENDING` | `Conflict` | As parcelas do plano ainda estão sendo geradas. Tente de novo em instantes. | Cancelar ou aditar antes de o financeiro abrir a conta do plano (T-291) |
| `CANCELLATION_TOTAL_MISMATCH` | `BusinessRule` | A devolução e a retenção precisam somar o total pago. | Campo `refund_cents` (RN-PLA-041) |
| `DATE_REQUIRED` | `BusinessRule` | Informe a data da devolução. | Campo `refunded_on`, com devolução maior que zero (RN-PLA-041) |
| `REFUND_DATE_IN_FUTURE` | `BusinessRule` | A data da devolução não pode ser futura. | Campo `refunded_on` (RN-PLA-041) |
| `REFUND_METHOD_REQUIRED` | `BusinessRule` | Escolha a forma da devolução. | Campo `refund_method`, com devolução maior que zero (RN-PLA-041) |
| `REFUND_METHOD_INVALID` | `BusinessRule` | Escolha uma forma de pagamento da lista. | Campo `refund_method` fora da RN-FIN-005 (RN-PLA-041) |
| `PLAN_ITEM_EXECUTED` | `BusinessRule` | "…" tem unidades realizadas e não sai do plano: reduza a quantidade. / Este item tem unidades realizadas: só a quantidade muda. | Aditivo que tira do plano, ou muda além da quantidade, item com unidade realizada; campos `items` e `items.N` (RN-PLA-033) |
| `QUANTITY_BELOW_DONE` | `BusinessRule` | A quantidade não pode ficar abaixo das N unidades realizadas. | Campo `items.N.quantity` (RN-PLA-033) |
| `PLAN_ITEM_CANCELLED` | `BusinessRule` | Este item foi cancelado e não muda mais. | Aditivo que muda item cancelado, campo `items.N` (RN-PLA-033) |
| `DISCOUNT_EXCEEDS_SUBTOTAL` | `BusinessRule` | O desconto do plano não pode ser maior que a soma dos itens. | Aditivo que deixa os itens abaixo do desconto congelado na aprovação, campo `items` (RN-PLA-012) |

### Receivables (PRD-006)

As violações das parcelas saem na aprovação do plano (`POST /treatment-plans/{plan}/approval`) e na proposta (`GET /treatment-plans/{plan}/installment-proposal`), com `code` `VALIDATION_FAILED` (T-277).

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PLAN_INSTALLMENTS_NOT_FOUND` | `NotFound` | Este plano não tem parcelas. | Plano não aprovado, de outra clínica ou de paciente removido (RN-PLA-005) |
| `PAYMENT_METHOD_REQUIRED` | `BusinessRule` | Escolha a forma de pagamento. | Campo `payment_method` (RN-PLA-021) |
| `PAYMENT_METHOD_INVALID` | `BusinessRule` | Escolha uma forma de pagamento da lista. | Campos `payment_method` e `installments.N.payment_method` (RN-FIN-005) |
| `INSTALLMENTS_COUNT_REQUIRED` | `BusinessRule` | Informe o número de parcelas. | Campo `installments_count`, sem `installments` (RN-PLA-021) |
| `INSTALLMENTS_COUNT_INVALID` | `BusinessRule` | O plano é aprovado com 1 a 24 parcelas. | Campos `installments_count` ou `installments` (RN-FIN-006, CA-FIN-006) |
| `INSTALLMENTS_TOTAL_MISMATCH` | `BusinessRule` | A soma das parcelas precisa ser igual ao valor do plano. | Campo `installments` (RN-FIN-003, CA-FIN-002) |
| `INSTALLMENT_AMOUNT_REQUIRED` | `BusinessRule` | Informe o valor da parcela. | Campo `installments.N.amount_cents` (RN-FIN-003) |
| `INSTALLMENT_AMOUNT_INVALID` | `BusinessRule` | O valor da parcela não pode ser negativo. | Campo `installments.N.amount_cents` (RN-FIN-003, T-278) |
| `INSTALLMENT_DUE_DATE_REQUIRED` | `BusinessRule` | Informe o vencimento da parcela. | Campo `installments.N.due_date` (RN-FIN-003) |
| `INSTALLMENT_DUE_DATE_INVALID` | `BusinessRule` | Data inválida. | Campos `first_due_date` e `installments.N.due_date` fora de `AAAA-MM-DD` (RN-FIN-002) |
| `DOWN_PAYMENT_INVALID` | `BusinessRule` | A entrada é a primeira parcela e precisa ter valor. | Campo `down_payment` com a primeira parcela de R$ 0,00 (RN-FIN-004, T-278) |

Pagamentos, estorno, nota fiscal e mudança de parcela (TP-3). As violações saem com `code` `VALIDATION_FAILED`; primeiro as de formato e de campo obrigatório, depois as regras do pagamento, todas de uma vez (T-283).

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `INSTALLMENT_NOT_FOUND` | `NotFound` | Parcela não encontrada. | Parcela que não é deste plano (RN-FIN-007, RN-FIN-010, RN-FIN-012) |
| `PAYMENT_NOT_FOUND` | `NotFound` | Pagamento não encontrado. | Pagamento que não é deste plano (RN-FIN-014) |
| `DATE_REQUIRED` | `BusinessRule` | Informe a data do pagamento. / Informe o vencimento. | Campos `paid_on` (RN-FIN-010) e `due_date` (RN-FIN-007) |
| `DATE_INVALID` | `BusinessRule` | Data inválida. | Campos `paid_on` e `due_date` fora de `AAAA-MM-DD` |
| `PAYMENT_AMOUNT_REQUIRED` | `BusinessRule` | Informe o valor recebido. | Campo `amount_cents` (RN-FIN-010) |
| `PAYMENT_AMOUNT_INVALID` | `BusinessRule` | Informe um valor maior que zero. | Campo `amount_cents` zero ou negativo (RN-FIN-010) |
| `PAYMENT_EXCEEDS_BALANCE` | `BusinessRule` | O valor é maior que o saldo da parcela. | Campo `amount_cents` (RN-FIN-013, CA-FIN-005) |
| `PAYMENT_DATE_IN_FUTURE` | `BusinessRule` | A data do pagamento não pode ser futura. | Campo `paid_on` (RN-FIN-010) |
| `PAYMENT_DATE_BEFORE_APPROVAL` | `BusinessRule` | A data do pagamento não pode ser anterior à aprovação do plano. | Campo `paid_on` (RN-FIN-010, CA-FIN-007) |
| `REVERSAL_REASON_REQUIRED` | `BusinessRule` | Informe o motivo do estorno. | Campo `reason` vazio (RN-FIN-014). Mais de 500 caracteres: `TEXT_TOO_LONG` |
| `PAYMENT_ALREADY_REVERSED` | `Conflict` | Este pagamento já foi estornado. | Segundo estorno do mesmo pagamento (RN-FIN-014) |
| `INSTALLMENT_ALREADY_PAID` | `Conflict` | Esta parcela já foi paga e não muda mais. | Mudar vencimento ou forma de parcela quitada (RN-FIN-007) |

Lista de planos e contas (`GET /plan-accounts`, TP-3b). Os filtros errados saem juntos, com `code` `VALIDATION_FAILED`. Datas usam `DATE_INVALID`; ids, `UUID_INVALID`.

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `ACCOUNT_STATUS_INVALID` | `BusinessRule` | Escolha em aberto, quitados ou em atraso. | Parâmetro `status` fora de `open`, `settled` e `overdue` (RN-FIN-023) |
| `PERIOD_KIND_INVALID` | `BusinessRule` | Escolha o período por vencimento ou por pagamento. | Parâmetro `period` fora de `due` e `paid` (D-052) |
| `PERIOD_INVALID` | `BusinessRule` | O início do período vem antes do fim. | `from` depois de `to`, no campo `to` (RN-FIN-023) |
| `PAGE_INVALID` | `BusinessRule` | Página inválida. | Página menor que 1 |

Relatórios financeiros do `Reporting` (`GET /reports/overdue` e `GET /reports/payments`, R-3). Os filtros errados saem juntos, com `code` `VALIDATION_FAILED`: `UUID_INVALID` (`responsible`, `price_table_id`, `generation`), `DATE_INVALID` (`from`, `to`), `PERIOD_INVALID` (`to`), `PAYMENT_METHOD_INVALID` (`payment_method`) e `PAGE_INVALID` (`page`).

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `DATE_REQUIRED` | `BusinessRule` | Informe o período do relatório. | Campos `from` e `to` dos recebimentos (RN-REL-024) |

Cancelamento e aditivo do plano (TP-4). As regras das parcelas do aditivo saem no `POST /treatment-plans/{plan}/amendments` e na prévia (`amendment-preview`), com `code` `VALIDATION_FAILED`.

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `ACCOUNT_CANCELLED` | `Conflict` | O plano foi cancelado e as parcelas não mudam mais. | Pagar, estornar ou mudar parcela de plano cancelado (RN-PLA-040, T-291). A nota fiscal ainda muda |
| `AMENDMENT_BELOW_PAID` | `BusinessRule` | O novo valor fica abaixo do que já foi pago. Para devolver, cancele o plano com devolução. | Campo `items` (RN-PLA-033, CA-PLA-008) |
| `AMENDMENT_DUE_DATE_REQUIRED` | `BusinessRule` | Todas as parcelas estão pagas: informe o vencimento da nova parcela. | Campo `new_installment.due_date` (RN-PLA-033). Data mal formada: `DATE_INVALID`; forma fora da lista: `PAYMENT_METHOD_INVALID` em `new_installment.payment_method` |

PDF do plano e recibo (TP-5, D-088). O PDF do orçamento recebe as condições propostas na query, como a prévia das parcelas (`installments_count`, `first_due_date`, `payment_method`), e responde os mesmos códigos dela (`INSTALLMENTS_COUNT_REQUIRED`, `INSTALLMENT_DUE_DATE_INVALID`, `PAYMENT_METHOD_REQUIRED`, `PAYMENT_METHOD_INVALID`). Falhas do armazenamento e do Gotenberg são as dos documentos do prontuário (`FILE_STORAGE_UNAVAILABLE`, `DOCUMENT_RENDERER_UNAVAILABLE`).

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PAYMENT_REVERSED` | `BusinessRule` | Pagamento estornado não tem recibo. | Recibo de pagamento estornado (RN-FIN-016) |

### Reporting (PRD-007)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `REPORT_TOO_LARGE` | `BusinessRule` | O relatório tem {n} linhas, e o PDF vai até 1.000. Filtre mais ou baixe em CSV. | Exportação acima do limite: 1.000 linhas no PDF e na impressão, 10.000 no CSV (RN-REL-010) |
| `REPORT_INVALID` | `BusinessRule` | Escolha um relatório da lista. | `report` do filtro salvo fora de `overdue`, `payments`, `birthdays`, `patients_to_return`, `attended_patients` |
| `FILTER_NAME_INVALID` | `BusinessRule` | Dê um nome de 3 a 60 caracteres. | `name` do filtro salvo, depois de juntar os espaços (RN-REL-026) |
| `SAVED_FILTER_DUPLICATED` | `BusinessRule` | Você já tem um filtro com este nome neste relatório. | Mesmo usuário e relatório, sem diferenciar maiúsculas nem acentos (RN-REL-026) |
| `SAVED_FILTERS_TOO_MANY` | `BusinessRule` | Você já tem 20 filtros salvos. Exclua um para salvar outro. | RN-REL-026; soma os filtros de todos os relatórios |
| `SAVED_FILTER_NOT_FOUND` | `NotFound` | Filtro salvo não encontrado. | Filtro que não existe, de outro usuário ou de outra clínica (ADR-0004) |
| `ORIENTATION_INVALID` | `BusinessRule` | Escolha retrato ou paisagem. | `orientation` do filtro salvo |
| `FILTER_NOT_OF_REPORT` | `BusinessRule` | Este relatório não tem este filtro. | Filtro salvo com campo de outro relatório; `field` diz qual |
| `RELATIVE_PERIOD_INVALID` | `BusinessRule` | Escolha um período da lista. | `period` fora de `current_month`, `previous_month`, `last_30_days`, ou em relatório sem período |
| `PERIOD_AMBIGUOUS` | `BusinessRule` | Escolha as datas ou um período, não os dois. | Filtro salvo com `period` e com `from` ou `to` |
| `DATE_REQUIRED` | `BusinessRule` | Informe o período do relatório. | Relatório que exige período, sem `from` ou `to` |
| `RETURN_MONTHS_INVALID` | `BusinessRule` | Escolha de 1 a 24 meses. | `months` dos pacientes para retorno (RN-REL-022) |
| `PAYMENT_METHOD_INVALID` | `BusinessRule` | Escolha uma forma de pagamento da lista. | `payment_method` dos recebimentos (RN-REL-024) |

### IdentityAccess (PRD-001)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `USER_KIND_INVALID` | `BusinessRule` | Escolha Profissional ou Colaborador. | RN-IAM-013 (`MemberProfile`) |
| `AGENDA_COLOR_INVALID` | `BusinessRule` | Cor de agenda inválida. | Fora das 6 cores do legado, RN-IAM-016 (`MemberProfile`) |
| `AGENDA_COLOR_REQUIRED` | `BusinessRule` | Escolha a cor da agenda do profissional. | RN-IAM-016 (`MemberProfile`) |
| `PROFESSIONAL_ONLY` | `BusinessRule` | Só profissionais têm cor de agenda e CRO. | Colaborador com cor ou CRO, RN-IAM-013 (`MemberProfile`) |
| `CRO_INCOMPLETE` | `BusinessRule` | Informe o número e a UF do CRO. | Só o número ou só a UF, RN-IAM-016 (`Cro`) |
| `CRO_INVALID` | `BusinessRule` | Número do CRO inválido: use até 8 dígitos. | RN-IAM-016 (`Cro`). A UF usa `STATE_INVALID`, no campo `cro_state` |
| `PASSWORD_TOO_SHORT` | `BusinessRule` | A senha precisa ter pelo menos 8 caracteres. | RN-IAM-012 (`Password`) |
| `PASSWORD_TOO_LONG` | `BusinessRule` | A senha pode ter no máximo 128 caracteres. | `Password` |
| `PASSWORD_CONFIRMATION_MISMATCH` | `BusinessRule` | A confirmação não é igual à senha. | RN-IAM-012, campo `password_confirmation` |
| `PASSWORD_TOO_COMMON` | `BusinessRule` | Esta senha aparece em listas de senhas vazadas. Escolha outra. | RN-IAM-012 (`PasswordPolicy`, lista local) |
| `CURRENT_PASSWORD_INVALID` | `BusinessRule` | A senha atual não confere. | Troca de senha, campo `current_password`. Vem junto com as violações da senha nova |
| `INVITATION_NOT_FOUND` | `NotFound` | Convite não encontrado. Confira o link ou peça um novo convite. | Token malformado ou desconhecido. Não diz qual dos dois |
| `INVITATION_EXPIRED` | `BusinessRule` | Este convite expirou. Peça um novo convite a quem convidou você. | Mais de 72 h, RN-IAM-010 |
| `INVITATION_ALREADY_USED` | `Conflict` | Este convite já foi usado. Faça login com o seu e-mail e senha. | Link de uso único, RN-IAM-010 |
| `INVITATION_REVOKED` | `BusinessRule` | Este convite não vale mais: foi cancelado ou trocado por um mais recente. Use o link do último e-mail que você recebeu ou peça um novo convite a quem convidou você. | O convite foi cancelado ou reenviado, na clínica (RN-IAM-036) ou no backoffice (RN-BKO-021); o link anterior deixa de valer |
| `EMAIL_IN_USE` | `Conflict` | Este e-mail já tem acesso ao OdontoApp. Use outro e-mail. | RN-IAM-011 e RN-IAM-019: um login por e-mail em toda a plataforma (D-027) |
| `TITULAR_ALREADY_EXISTS` | `Conflict` | Esta conta já tem um titular. A troca de titular é feita pelo backoffice. | RN-IAM-014. Também no reenvio do convite depois que o titular aceitou (RN-BKO-021) |
| `USER_NOT_FOUND` | `NotFound` | Usuário não encontrado. | Usuário inexistente ou de outra conta (RN-IAM-001) |
| `CLINIC_NOT_FOUND` | `NotFound` | Clínica não encontrada. | O mesmo código de Clinics: convite do titular para clínica inexistente |
| `INVALID_CREDENTIALS` | `BusinessRule` | E-mail ou senha incorretos. | Login. A mesma resposta para e-mail desconhecido e senha errada (RN-IAM-017) |
| `CAPTCHA_REQUIRED` | `BusinessRule` | Confirme que você não é um robô para continuar. | Login após 3 falhas em 15 min sem o desafio (D-032), ou cadastro pelo site sem ele (RN-ASS-023). Violação no campo `captcha` |
| `CAPTCHA_INVALID` | `BusinessRule` | O desafio de segurança expirou ou não foi resolvido. Tente de novo. | Desafio adulterado, vencido, não resolvido ou já usado (D-032). Violação no campo `captcha` |
| `ACCOUNT_NOT_ACTIVE` | `NotAllowed` | Esta conta está {situação}. Fale com o suporte do OdontoApp. | Login com a senha certa em conta pendente, recusada, suspensa ou encerrada, e qualquer requisição de conta suspensa, que encerra a sessão (RN-IAM-005, RN-BKO-023, D-033). `reasons[0]` é `ACCOUNT_STATUS`, com `status` |
| `ACCOUNT_DELINQUENT` | `PaymentRequired` | O acesso desta conta está bloqueado por pendência financeira. Procure o titular da conta. | Conta inadimplente, em toda rota com login fora da lista aberta (RN-ASS-062, T-375). O front leva à tela de inadimplência |
| `FORBIDDEN` | `NotAllowed` | Você não tem permissão para esta ação. | Falta a permissão que o caso de uso exige (RN-IAM-020, ADR-0015). `reasons[0]` é `MISSING_PERMISSION` com a chave em `missing_permission` |
| `PERMISSION_UNKNOWN` | `BusinessRule` | Permissão desconhecida. | Chave fora do catálogo ao alterar permissões (RN-IAM-028). Violação no campo `permissions.N` |
| `PERMISSION_CHANGE_NOT_ALLOWED` | `NotAllowed` | Ninguém altera as próprias permissões. / As permissões do titular não podem ser alteradas: ele tem todas, sempre. | As próprias permissões ou as do titular (RN-IAM-023, CA-IAM-005) |
| `PERMISSION_MANAGEMENT_NOT_ALLOWED` | `NotAllowed` | Só o titular e os profissionais alteram permissões de outros usuários. / Só o titular altera as permissões de outro profissional. | Colaborador alterando permissões, ou profissional alterando as de outro profissional (RN-IAM-022, D-031, CA-IAM-004) |
| `USER_KIND_CHANGE_NOT_ALLOWED` | `NotAllowed` | Só o titular e os profissionais mudam o tipo de um usuário. / Só o titular muda o tipo de um profissional. | Mudança de tipo fora da prerrogativa (RN-IAM-024, D-031) |
| `USER_REMOVAL_NOT_ALLOWED` | `NotAllowed` | Ninguém remove o próprio usuário. / O titular da conta não pode ser removido. / Só o titular remove um profissional. | Remoção fora da prerrogativa (RN-IAM-036, D-057); além disso, remover exige `users.delete` |
| `USER_REACTIVATION_NOT_ALLOWED` | `NotAllowed` | Só o titular reativa um usuário removido. | Reativação por quem não é o titular (RN-IAM-036) |
| `USER_ALREADY_REMOVED` | `Conflict` | Este usuário já foi removido. | Remover de novo (RN-IAM-036) |
| `USER_NOT_REMOVED` | `Conflict` | Este usuário está ativo. | Reativar um usuário ativo (RN-IAM-036) |
| `PASSWORD_RESET_NOT_FOUND` | `NotFound` | Link de recuperação não encontrado. Confira o link ou peça um novo na tela de login. | Token malformado ou desconhecido (RN-IAM-035). Não diz qual dos dois |
| `PASSWORD_RESET_INVALID` | `BusinessRule` | Este link de recuperação não vale mais. Peça um novo na tela de login. | Link usado, vencido (60 min), trocado por um pedido mais novo, ou de usuário removido (RN-IAM-035, RN-IAM-036) |

**Login bloqueado.** Após 5 falhas em 1 minuto para o mesmo e-mail e IP, o login responde **429 `TOO_MANY_REQUESTS`** (código da borda HTTP), com `Retry-After` em segundos (RN-IAM-017). O bloqueio vem antes de conferir a senha.

**Recuperação de senha limitada.** Mais de 5 pedidos em 1 minuto para o mesmo e-mail e IP, ou para o mesmo IP com qualquer e-mail, respondem **429 `TOO_MANY_REQUESTS`** com `Retry-After` (RN-IAM-035). Fora isso, o pedido responde sempre 202, exista ou não o e-mail.

### Backoffice (PRD-008, ADR-0016)

Estes códigos aparecem nas telas do backoffice e nos comandos de operador, não na API. Cada tela mostra a violação no campo; o que não tem campo vira aviso com o código.

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `INVALID_CREDENTIALS` | `BusinessRule` | E-mail ou senha incorretos. | Login do operador. A mesma resposta para e-mail desconhecido, senha errada e operador desativado (RN-BKO-006) |
| `OPERATOR_LOCKED` | `NotAllowed` | Acesso bloqueado por excesso de tentativas. Tente de novo em N min. | 5 falhas (senha ou código) bloqueiam por 15 min, mesmo com a senha certa (RN-BKO-006, CA-BKO-005) |
| `LOGIN_EXPIRED` | `NotAllowed` | Sua entrada expirou. Digite o e-mail e a senha de novo. | Etapa do login sem entrada em andamento, ou parada há 10 min (RN-BKO-009) |
| `LOGIN_STEP_INVALID` | `Conflict` | Esta etapa da entrada não vale agora. Siga a etapa indicada. | Etapa fora de ordem: código antes da troca de senha, por exemplo (CA-BKO-012) |
| `SECOND_FACTOR_INVALID` | `BusinessRule` | Código inválido ou já usado. | Código errado, de outra janela ou já usado; código de recuperação usado. Conta para o bloqueio (RN-BKO-013) |
| `SECOND_FACTOR_ALREADY_ACTIVE` | `Conflict` | O autenticador já está ativo. | Cadastro de autenticador com outro já ativo (RN-BKO-011) |
| `STEP_UP_REQUIRED` | `NotAllowed` | Digite de novo o código do autenticador para confirmar esta ação. | Ação sensível com o último código há mais de 15 min (RN-BKO-016) |
| `OPERATOR_SESSION_ENDED` | `NotAllowed` | Sua sessão terminou. Entre de novo. | Sessão sem operador, ou operador desativado ou com 2FA redefinido (RN-BKO-008, RN-BKO-014) |
| `OPERATOR_PASSWORD_TOO_SHORT` | `BusinessRule` | A senha precisa ter pelo menos 12 caracteres. | RN-BKO-005, campo `password` |
| `PASSWORD_TOO_LONG` | `BusinessRule` | A senha pode ter no máximo 128 caracteres. | O mesmo código de IdentityAccess, campo `password` |
| `PASSWORD_CONFIRMATION_MISMATCH` | `BusinessRule` | A confirmação não é igual à senha. | O mesmo código de IdentityAccess, campo `password_confirmation` |
| `PASSWORD_TOO_COMMON` | `BusinessRule` | Esta senha aparece em listas de senhas vazadas. Escolha outra. | RN-BKO-005. A mesma lista local de IdentityAccess, agora no Shared |
| `PASSWORD_UNCHANGED` | `BusinessRule` | A nova senha precisa ser diferente da provisória. | Primeiro acesso (RN-BKO-011), campo `password` |
| `OPERATOR_PASSWORD_ALREADY_CHANGED` | `Conflict` | A senha provisória já foi trocada. | Troca de senha provisória repetida (RN-BKO-011) |
| `OPERATOR_EMAIL_IN_USE` | `Conflict` | Já existe um operador com este e-mail. | Comando `create` (RN-BKO-008) |
| `OPERATOR_NOT_FOUND` | `NotFound` | Operador não encontrado. | Comandos de operador com e-mail desconhecido |
| `REASON_REQUIRED` | `BusinessRule` | Informe o motivo. | Comandos `deactivate`, `reset-password` e `reset-2fa`, troca de contratante e troca de titular sem motivo (RN-BKO-010, RN-BKO-016). Violação no campo `reason` |
| `REASON_TOO_LONG` | `BusinessRule` | O motivo pode ter no máximo 500 caracteres. | Idem, campo `reason` |
| `OPERATOR_REQUIRED` | `NotAllowed` | Esta ação é feita só no backoffice, por um operador conectado. | Caso de uso `#[RequiresOperator]` chamado sem operador na sessão do backoffice (T-099) |
| `TITULAR_NOT_FOUND` | `Conflict` | Esta conta ainda não tem titular. Envie de novo o convite do titular. | Troca de titular em conta sem titular (RN-BKO-025) |
| `TITULAR_UNCHANGED` | `BusinessRule` | Este usuário já é o titular da conta. | Troca de titular para o próprio titular (RN-BKO-025) |

Nas telas de contas também aparecem códigos dos módulos: `VALIDATION_FAILED` com as violações de cada campo, `CLINIC_DOCUMENT_IN_USE`, `CLINIC_NOT_FOUND`, `EMAIL_IN_USE`, `TITULAR_ALREADY_EXISTS`, `USER_NOT_FOUND` e `VERSION_CONFLICT`. A troca de contratante e a troca de titular pedem o código do autenticador e respondem `STEP_UP_REQUIRED` sem ele.

Pelo HTTP, o host do backoffice responde **404** a IP fora da lista e a rota que não é do painel (RN-BKO-002). Não há corpo `problem+json`: o host parece não existir.

### Subscriptions (PRD-009, ADR-0013)

Quase todos aparecem só nas telas do backoffice. Os que a API devolve dizem isso na origem.

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `PLAN_PRICE_REQUIRED` | `BusinessRule` | Informe o preço. | Campo `price` do plano em branco (RN-ASS-002) |
| `PLAN_PRICE_INVALID` | `BusinessRule` | Informe o preço em reais, por exemplo 199,90. | Campo `price`: texto que não é preço, ou valor negativo (RN-ASS-002) |
| `PLAN_FREE_ON_SITE` | `BusinessRule` | Plano com preço zero não pode aparecer no site. | Campo `price`: preço zero em plano visível no site (RN-ASS-002) |
| `PLAN_PERIOD_INVALID` | `BusinessRule` | Escolha mensal ou anual. | Campo `billing_period` (RN-ASS-002) |
| `PLAN_LIMIT_INVALID` | `BusinessRule` | Informe um número inteiro de 1 a 999.999, ou deixe em branco para ilimitado. | Campos `max_professionals`, `max_users` e `max_exam_storage_gb` (RN-ASS-004) |
| `SUBSCRIPTION_PLAN_NOT_FOUND` | `NotFound` | Plano não encontrado. | Plano inexistente (RN-ASS-001) |
| `SUBSCRIPTION_PLAN_UNCHANGED` | `Conflict` | Este plano já está ativo. / Este plano já está desativado. | Ativar ou desativar de novo (RN-ASS-006) |
| `SUBSCRIPTION_PLAN_REQUIRED` | `BusinessRule` | Escolha o plano. | Campo `plan_id`: conta nova ou "Definir plano" sem escolher (RN-ASS-025). API: pedido de troca sem plano (RN-ASS-070) |
| `SUBSCRIPTION_PLAN_UNAVAILABLE` | `BusinessRule` | Este plano está desativado. Escolha outro. / Este plano não está disponível. Escolha outro. | Plano desativado ou desconhecido (RN-ASS-006, CA-ASS-009). API: pedido de troca para plano fora do site (RN-ASS-070) |
| `SUBSCRIPTION_ALREADY_EXISTS` | `Conflict` | Esta conta já tem um plano. | "Definir plano" em conta que já tem um (RN-ASS-025) |
| `SUBSCRIPTION_NOT_FOUND` | `NotFound` | Esta conta ainda não tem plano. | Prorrogar o teste de conta sem plano (RN-ASS-043). API: pedir troca sem ter plano (RN-ASS-070) |
| `SUBSCRIPTION_TITULAR_ONLY` | `NotAllowed` | Só o titular da conta vê a assinatura. / Só o titular da conta pede a troca de plano. | `GET /subscription`, `/subscription/usage` e `/subscription/plan-changes` por quem não é o titular, com qualquer permissão (RN-ASS-012, RN-ASS-072) |
| `TRIAL_END_INVALID` | `BusinessRule` | Informe a nova data de fim do teste. | Campo `trial_ends_on` em branco ou com data que não existe (RN-ASS-043) |
| `TRIAL_END_NOT_LATER` | `BusinessRule` | A nova data precisa ser depois de dd/mm/aaaa. | Campo `trial_ends_on` igual ou anterior ao fim atual (RN-ASS-043) |
| `TRIAL_ENDED` | `Conflict` | O período de teste desta conta já terminou. | Prorrogar depois do último dia, no fuso da clínica (RN-ASS-043) |
| `INVOICE_NOT_FOUND` | `NotFound` | Fatura não encontrada. | Fatura inexistente ou de outra conta (RN-BKO-029) |
| `INVOICE_NOT_OPEN` | `Conflict` | Só uma fatura em aberto recebe pagamento. (ou desconto, ou é cancelada) | Fatura já paga ou cancelada (RN-ASS-053, RN-ASS-054) |
| `INVOICE_NOT_PAID` | `Conflict` | Esta fatura não tem pagamento para estornar. | Estorno sem pagamento (RN-ASS-054) |
| `INVOICE_CANCELLED` | `Conflict` | Esta fatura foi cancelada: não recebe nota fiscal. | Nota em fatura cancelada (RN-ASS-057) |
| `PAYMENT_DATE_INVALID` | `BusinessRule` | Informe a data do pagamento. | Campo `paid_on` (RN-ASS-053) |
| `PAYMENT_DATE_IN_FUTURE` | `BusinessRule` | A data do pagamento não pode ser futura. | Campo `paid_on`, no fuso da clínica (RN-ASS-053) |
| `PAYMENT_METHOD_REQUIRED` | `BusinessRule` | Escolha a forma de pagamento. | Campo `method` (RN-ASS-053) |
| `PAYMENT_AMOUNT_INVALID` | `BusinessRule` | Informe o valor recebido em reais, por exemplo 199,90. | Campo `amount` em branco, zero ou ilegível (RN-ASS-053) |
| `PAYMENT_AMOUNT_MISMATCH` | `BusinessRule` | O valor recebido precisa ser igual ao da fatura. Se o combinado foi menor, conceda antes o desconto. | Campo `amount` (RN-ASS-053) |
| `DISCOUNT_INVALID` | `BusinessRule` | Informe o desconto em reais, por exemplo 50,00. | Campo `discount` (RN-ASS-054) |
| `DISCOUNT_TOO_HIGH` | `BusinessRule` | O desconto precisa ser menor que o preço. Para isentar, cancele a fatura. | Campo `discount` (RN-ASS-054) |
| `FISCAL_NOTE_DATE_INVALID` | `BusinessRule` | Informe a data da nota. | Campo `issued_on` (RN-ASS-057) |
| `FISCAL_NOTE_DATE_IN_FUTURE` | `BusinessRule` | A data da nota não pode ser futura. | Campo `issued_on` (RN-ASS-057) |
| `FISCAL_FILE_TOO_LARGE` | `BusinessRule` | O arquivo pode ter no máximo 5 MB. | Campos `pdf` e `xml` (RN-ASS-057) |
| `FISCAL_FILE_TYPE_NOT_ALLOWED` | `BusinessRule` | Envie um arquivo PDF. / Envie um arquivo XML. | Campos `pdf` e `xml`, pelo conteúdo (RN-ASS-057) |
| `FISCAL_NOTE_NOT_FOUND` | `NotFound` | Nota fiscal não encontrada. | API: fatura de outra conta, sem nota ou sem o arquivo pedido (RN-ASS-057) |
| `FISCAL_NOTE_LINK_INVALID` | `NotAllowed` | O link da nota expirou ou não é válido. Baixe a nota de novo. | API: link de download vencido ou alterado (RN-ASS-057) |
| `PAYMENT_INSTRUCTIONS_REQUIRED` | `BusinessRule` | Escreva as instruções de pagamento. | Campo `instructions` (RN-ASS-052) |
| `PAYMENT_INSTRUCTIONS_TOO_LONG` | `BusinessRule` | Use no máximo 2.000 caracteres. | Campo `instructions` (RN-ASS-052) |
| `SUBSCRIPTION_ALREADY_CURRENT` | `Conflict` | Esta conta já está na versão atual do plano. | Passar de versão de novo (RN-ASS-005) |
| `ACCOUNTS_REQUIRED` | `BusinessRule` | Escolha ao menos uma conta. | Campo `accounts` em "Passar contas para a versão atual" (RN-ASS-005) |
| `ACCOUNT_ALREADY_SUSPENDED` | `Conflict` | Esta conta já está suspensa. | Suspender de novo (RN-BKO-023) |
| `ACCOUNT_NOT_SUSPENDED` | `Conflict` | Esta conta não está suspensa. | Reativar conta que não está suspensa (RN-BKO-023) |
| `PLAN_CHANGE_SAME_PLAN` | `BusinessRule` | Este já é o plano da conta. Escolha outro. | API: campo `plan_id` do pedido de troca (RN-ASS-070) |
| `PLAN_CHANGE_NOT_FOUND` | `NotFound` | Pedido de troca de plano não encontrado. | Confirmar ou recusar pedido inexistente ou de outra conta (RN-ASS-070) |
| `PLAN_CHANGE_NOT_OPEN` | `Conflict` | Este pedido já foi decidido ou trocado por outro. Recarregue a página. | Confirmar ou recusar de novo (RN-ASS-070) |
| `COMPANY_NAME_REQUIRED` | `BusinessRule` | Informe a razão social. | API pública: campo `legal_name` do cadastro (CA-ASS-011) |
| `TRADE_NAME_REQUIRED` | `BusinessRule` | Informe o nome fantasia. | API pública: campo `trade_name` (CA-ASS-011) |
| `MUNICIPAL_REGISTRATION_REQUIRED` | `BusinessRule` | Informe a inscrição municipal. | API pública: campo `municipal_registration`, só pessoa jurídica (CA-ASS-011, CA-ASS-015) |
| `PHONE_REQUIRED` | `BusinessRule` | Informe o telefone comercial. | API pública: campo `commercial_phone` (CA-ASS-011) |
| `FISCAL_ADDRESS_REQUIRED` | `BusinessRule` | Informe o endereço fiscal. | API pública: campo `fiscal_address` todo em branco (RN-ASS-026) |
| `BUSINESS_ADDRESS_REQUIRED` | `BusinessRule` | Informe o endereço comercial. | API pública: campo `commercial_address` todo em branco (CA-ASS-011) |
| `TERMS_NOT_ACCEPTED` | `BusinessRule` | Aceite os Termos de Uso para continuar. / Aceite a Política de Privacidade para continuar. | API pública: campos `terms_version` e `privacy_version` em branco (RN-ASS-020) |
| `TERMS_OUTDATED` | `BusinessRule` | Os Termos de Uso mudaram. / A Política de Privacidade mudou. Recarregue a página, leia e aceite de novo. | API pública: versão aceita diferente da que está em vigor (RN-ASS-020) |
| `SIGNUP_NOT_POSSIBLE` | `Conflict` | Não foi possível concluir o cadastro. Fale com o suporte do OdontoApp. | API pública: CPF, CNPJ ou e-mail já usado, sem dizer qual (RN-ASS-022, CA-ASS-016) |
| `SIGNUP_LINK_INVALID` | `BusinessRule` | Este link não vale mais: ele já foi usado ou foi trocado por um mais recente. | API pública: link do e-mail errado, usado ou trocado (RN-ASS-021) |
| `SIGNUP_LINK_EXPIRED` | `BusinessRule` | Este link venceu. Peça outro para confirmar o seu e-mail. | API pública: link com mais de 24 h (RN-ASS-021) |
| `SIGNUP_NOT_FOUND` | `NotFound` | Cadastro não encontrado. | API pública: reenviar o link de pedido inexistente, já confirmado ou com mais de 7 dias (RN-ASS-021). Backoffice: pedido inexistente ou já decidido (RN-ASS-030) |
| `SIGNUP_ALREADY_DECIDED` | `Conflict` | Este cadastro já foi decidido. | Decidir de novo o mesmo pedido (RN-ASS-031, RN-ASS-032) |
| `SIGNUP_EXPIRED` | `Conflict` | Este cadastro expirou: passou de 30 dias sem decisão. A clínica precisa se cadastrar de novo. | Aprovar ou recusar pedido vencido (RN-ASS-033) |

### Borda HTTP

Erros levantados pelo framework, antes ou fora do domínio.

| `code` | HTTP | Mensagem | Quando |
|---|---|---|---|
| `VALIDATION_FAILED` | 422 | Há dados inválidos. Corrija os campos indicados. | Form Request recusou a forma da entrada (as violações vêm em `violations[]`) |
| `UNAUTHENTICATED` | 401 | Faça login para continuar. | Rota protegida sem sessão |
| `FORBIDDEN` | 403 | Você não tem permissão para esta ação. | Recusa do framework (política, origem), sem `reasons`. A falta de permissão do domínio usa o mesmo código, com `reasons[]` (ver IdentityAccess) |
| `NOT_FOUND` | 404 | Não encontrado. | Rota inexistente ou registro não encontrado pelo framework |
| `METHOD_NOT_ALLOWED` | 405 | Esta operação não é aceita neste endereço. | Método HTTP errado |
| `BAD_REQUEST` | 400 | A requisição não pôde ser entendida. | Requisição malformada |
| `PAYLOAD_TOO_LARGE` | 413 | O conteúdo enviado é grande demais. | Corpo acima do limite |
| `UNSUPPORTED_MEDIA_TYPE` | 415 | Formato de conteúdo não suportado. | `Content-Type` não aceito |
| `SESSION_EXPIRED` | 419 | Sua sessão expirou. Recarregue a página e tente de novo. | Token CSRF inválido ou vencido |
| `TOO_MANY_REQUESTS` | 429 | Muitas tentativas. Aguarde um pouco e tente de novo. | Limite de requisições |
| `SERVICE_UNAVAILABLE` | 503 | Serviço indisponível no momento. Tente de novo em instantes. | Modo de manutenção |
| `HTTP_ERROR` | o do erro | A requisição não pôde ser atendida. | Outro 4xx sem código próprio |
| `INTERNAL_ERROR` | 500 | Ocorreu um erro inesperado. Tente de novo; se continuar, informe o código de correlação ao suporte. | Qualquer erro não previsto, e todo 5xx que não seja 503 |

**Violações da validação de forma.** No `VALIDATION_FAILED` do Form Request, o `code` de cada violação é o nome da regra do Laravel em `SCREAMING_SNAKE_CASE`: `REQUIRED`, `EMAIL`, `MAX`, `INTEGER`, `REQUIRED_IF`, `UUID` etc. Regra em objeto vira `INVALID`. A mensagem vem de `lang/pt_BR/validation.php`. Regra de negócio não usa esses códigos: ela é validada no domínio, com código próprio.

Os módulos acrescentam suas seções aqui, na mesma mudança que cria o código.

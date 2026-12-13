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
- `reasons` vem sempre, vazio quando não há motivo a detalhar. Cada motivo tem `code`, `message` e campos próprios do motivo, em `snake_case`. Hoje há um só: `MISSING_PERMISSION`, com `missing_permission` (a chave que falta). O front usa a chave para explicar a recusa (RN-IAM-020).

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
| `CPF_INVALID` | `BusinessRule` | CPF inválido. | `Cpf` |
| `CNPJ_INVALID` | `BusinessRule` | CNPJ inválido. | `Cnpj` |
| `CEP_INVALID` | `BusinessRule` | CEP inválido. | `Cep` |
| `PHONE_INVALID` | `BusinessRule` | Telefone inválido. Informe o DDD e o número. | `Phone` |
| `EMAIL_INVALID` | `BusinessRule` | E-mail inválido. | `Email` |
| `PERSON_NAME_REQUIRED` | `BusinessRule` | Informe o nome. | `PersonName` |
| `PERSON_NAME_TOO_LONG` | `BusinessRule` | O nome pode ter no máximo 150 caracteres. | `PersonName` |
| `PERSON_NAME_INVALID` | `BusinessRule` | O nome só pode ter letras, espaços, apóstrofo, hífen e ponto. | `PersonName` |
| `STATE_INVALID` | `BusinessRule` | UF inválida. | Fora das 27 UFs (`StateCode`). Passou de Clinics para o Shared na entrega 2 (T-062) |

### Clinics (PRD-001, PRD-009)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `TEXT_REQUIRED` | `BusinessRule` | Preencha este campo. | Texto obrigatório em branco (`FreeText`, `MunicipalRegistration`) |
| `TEXT_TOO_LONG` | `BusinessRule` | Use no máximo N caracteres. | Texto acima do limite do campo (`FreeText`) |
| `TEXT_INVALID` | `BusinessRule` | Texto inválido. | Texto que não é UTF-8 válido (`FreeText`) |
| `MUNICIPAL_REGISTRATION_INVALID` | `BusinessRule` | Inscrição municipal inválida: use letras, números, ponto, hífen, barra ou espaço (até 30). | RN-ASS-027 (`MunicipalRegistration`) |
| `CONTRACTOR_TYPE_INVALID` | `BusinessRule` | Escolha pessoa jurídica ou pessoa física. | RN-ASS-025a (`Contractor`) |
| `TIME_ZONE_INVALID` | `BusinessRule` | Fuso horário inválido. | Fuso que não existe (`ClinicProfile`) |
| `CLINIC_DOCUMENT_IN_USE` | `Conflict` | Já existe uma conta com este CNPJ/CPF. | RN-ASS-022: o documento já tem conta. Só o backoffice vê este código; o cadastro pelo site (fase 3) responde com a mensagem genérica da regra |
| `CLINIC_NOT_FOUND` | `NotFound` | Clínica não encontrada. | Clínica inexistente ou de outra conta (RN-IAM-001) |

Os campos de endereço vêm aninhados em `violations[].field`: `fiscal_address.cep`, `commercial_address.state` etc.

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
| `EMAIL_IN_USE` | `Conflict` | Este e-mail já tem acesso ao OdontoApp. Use outro e-mail. | RN-IAM-011 e RN-IAM-019: um login por e-mail em toda a plataforma (D-027) |
| `TITULAR_ALREADY_EXISTS` | `Conflict` | Esta conta já tem um titular. A troca de titular é feita pelo backoffice. | RN-IAM-014 |
| `USER_NOT_FOUND` | `NotFound` | Usuário não encontrado. | Usuário inexistente ou de outra conta (RN-IAM-001) |
| `CLINIC_NOT_FOUND` | `NotFound` | Clínica não encontrada. | O mesmo código de Clinics: convite do titular para clínica inexistente |
| `INVALID_CREDENTIALS` | `BusinessRule` | E-mail ou senha incorretos. | Login. A mesma resposta para e-mail desconhecido e senha errada (RN-IAM-017) |
| `CAPTCHA_REQUIRED` | `BusinessRule` | Confirme que você não é um robô para continuar. | Login após 3 falhas em 15 min sem o desafio (D-032). Violação no campo `captcha` |
| `CAPTCHA_INVALID` | `BusinessRule` | O desafio de segurança expirou ou não foi resolvido. Tente de novo. | Desafio adulterado, vencido, não resolvido ou já usado (D-032). Violação no campo `captcha` |
| `ACCOUNT_NOT_ACTIVE` | `NotAllowed` | Esta conta está {situação}. Fale com o suporte do OdontoApp. | Login com a senha certa em conta pendente, recusada, suspensa ou encerrada (RN-IAM-005, D-033) |
| `FORBIDDEN` | `NotAllowed` | Você não tem permissão para esta ação. | Falta a permissão que o caso de uso exige (RN-IAM-020, ADR-0015). `reasons[0]` é `MISSING_PERMISSION` com a chave em `missing_permission` |
| `PERMISSION_UNKNOWN` | `BusinessRule` | Permissão desconhecida. | Chave fora do catálogo ao alterar permissões (RN-IAM-028). Violação no campo `permissions.N` |
| `PERMISSION_CHANGE_NOT_ALLOWED` | `NotAllowed` | Ninguém altera as próprias permissões. / As permissões do titular não podem ser alteradas: ele tem todas, sempre. | As próprias permissões ou as do titular (RN-IAM-023, CA-IAM-005) |
| `PERMISSION_MANAGEMENT_NOT_ALLOWED` | `NotAllowed` | Só o titular e os profissionais alteram permissões de outros usuários. / Só o titular altera as permissões de outro profissional. | Colaborador alterando permissões, ou profissional alterando as de outro profissional (RN-IAM-022, D-031, CA-IAM-004) |
| `USER_KIND_CHANGE_NOT_ALLOWED` | `NotAllowed` | Só o titular e os profissionais mudam o tipo de um usuário. / Só o titular muda o tipo de um profissional. | Mudança de tipo fora da prerrogativa (RN-IAM-024, D-031) |

**Login bloqueado.** Após 5 falhas em 1 minuto para o mesmo e-mail e IP, o login responde **429 `TOO_MANY_REQUESTS`** (código da borda HTTP), com `Retry-After` em segundos (RN-IAM-017). O bloqueio vem antes de conferir a senha.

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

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
  "violations": [
    { "field": "cpf", "code": "CPF_INVALID", "message": "CPF inválido." }
  ],
  "correlation_id": "0193b4c2-7e10-7a3f-9c1d-2e3f4a5b6c7d"
}
```

- `title`: nome do status em pt-BR. `detail`: a mensagem para o usuário.
- `violations` vem sempre, vazio quando o erro não é de campo.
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

### Clinics (PRD-001, PRD-009)

| `code` | Tipo | Mensagem | Origem |
|---|---|---|---|
| `TEXT_REQUIRED` | `BusinessRule` | Preencha este campo. | Texto obrigatório em branco (`FreeText`, `MunicipalRegistration`) |
| `TEXT_TOO_LONG` | `BusinessRule` | Use no máximo N caracteres. | Texto acima do limite do campo (`FreeText`) |
| `TEXT_INVALID` | `BusinessRule` | Texto inválido. | Texto que não é UTF-8 válido (`FreeText`) |
| `STATE_INVALID` | `BusinessRule` | UF inválida. | Fora das 27 UFs (`StateCode`) |
| `MUNICIPAL_REGISTRATION_INVALID` | `BusinessRule` | Inscrição municipal inválida: use letras, números, ponto, hífen, barra ou espaço (até 30). | RN-ASS-027 (`MunicipalRegistration`) |
| `CONTRACTOR_TYPE_INVALID` | `BusinessRule` | Escolha pessoa jurídica ou pessoa física. | RN-ASS-025a (`Contractor`) |
| `TIME_ZONE_INVALID` | `BusinessRule` | Fuso horário inválido. | Fuso que não existe (`ClinicProfile`) |
| `CLINIC_DOCUMENT_IN_USE` | `Conflict` | Já existe uma conta com este CNPJ/CPF. | RN-ASS-022: o documento já tem conta. Só o backoffice vê este código; o cadastro pelo site (fase 3) responde com a mensagem genérica da regra |
| `CLINIC_NOT_FOUND` | `NotFound` | Clínica não encontrada. | Clínica inexistente ou de outra conta (RN-IAM-001) |

Os campos de endereço vêm aninhados em `violations[].field`: `fiscal_address.cep`, `commercial_address.state` etc.

### Borda HTTP

Erros levantados pelo framework, antes ou fora do domínio.

| `code` | HTTP | Mensagem | Quando |
|---|---|---|---|
| `VALIDATION_FAILED` | 422 | Há dados inválidos. Corrija os campos indicados. | Form Request recusou a forma da entrada (as violações vêm em `violations[]`) |
| `UNAUTHENTICATED` | 401 | Faça login para continuar. | Rota protegida sem sessão |
| `FORBIDDEN` | 403 | Você não tem permissão para esta ação. | Recusa do framework (política, origem) |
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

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

Os módulos acrescentam suas seções aqui, na mesma mudança que cria o código.

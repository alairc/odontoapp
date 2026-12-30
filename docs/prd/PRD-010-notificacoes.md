# PRD-010 — Notificações por e-mail

Módulo: `Notifications`. Sigla: `RN-NOT`. Técnica no [ADR-0012](../adr/0012-notificacoes-por-email.md).

> **D-093 (2026-12-30):** o módulo entrega os avisos por e-mail da plataforma. Não há envio automático ao paciente na v1 (D-048). O lembrete de consulta é um botão que abre o WhatsApp (RN-AGE-031).

## 1. Regras

| ID | Regra | Status |
|---|---|---|
| RN-NOT-001 | O e-mail **sem** link ou código secreto é registrado junto com a ação que o causou e enviado logo depois, sem fazer a pessoa esperar. O módulo dono do assunto decide quando avisar e o que dizer. | Nova (D-093) |
| RN-NOT-002 | O e-mail **com** link ou código secreto (convite, recuperar senha, link de anamnese) sai na hora e nunca fica gravado. | Nova (D-093) |
| RN-NOT-003 | O envio tem até **5 tentativas em 6 horas**: na hora e depois de 5 min, 30 min, 2 h e 6 h. Depois disso, fica como "falhou". | Nova (D-093) |
| RN-NOT-004 | Cada aviso tem uma **chave única** na conta. O mesmo aviso nunca é registrado duas vezes. Numa queda no meio do envio, o e-mail pode sair repetido: é melhor repetir do que perder. | Nova (D-093) |
| RN-NOT-005 | Ficam guardados tipo, conta, e-mail do destinatário, situação, tentativas e datas. O texto só existe enquanto o aviso espera para sair. O registro é apagado **180 dias** depois de criado. | Nova (D-093) |
| RN-NOT-006 | Se o e-mail com segredo não sai, a ação continua valendo e a tela avisa. **Convite:** pede para reenviar. **Link de anamnese:** pede para copiar ou abrir no WhatsApp. **Recuperar senha:** a resposta não muda (RN-IAM-035), e a falha vai para o log, sem o endereço. | Nova (D-093) |
| RN-NOT-007 | Os textos são fixos da plataforma, em português e em texto simples. A clínica não os edita na v1. | Nova (D-093) |

## 2. Avisos que usam o registro

| Aviso | Regra |
|---|---|
| Troca de titular, para o antigo e o novo | RN-BKO-025 |
| Avisos da assinatura sem segredo | PRD-009, com a fase de assinaturas |

## 3. Fora da v1

- Lembrete automático por e-mail, WhatsApp ou SMS, e confirmação pelo paciente (P-05).
- Central de avisos dentro do sistema.
- E-mail devolvido depois de aceito pelo servidor.
- Lista de falhas no backoffice: entra com as telas de assinatura.

## 4. Critérios de aceite

- CA-NOT-001: com o servidor de e-mail fora do ar, trocar o titular funciona; quando ele volta, os dois e-mails saem uma vez cada.
- CA-NOT-002: depois da 5ª falha, o aviso não é mais tentado e o texto não está mais no banco.
- CA-NOT-003: com o servidor fora do ar, convidar um usuário responde sucesso e diz que o e-mail não saiu; "Reenviar convite" manda um link novo.
- CA-NOT-004: com o servidor fora do ar, "Esqueci minha senha" responde o mesmo para um e-mail cadastrado e para um desconhecido.

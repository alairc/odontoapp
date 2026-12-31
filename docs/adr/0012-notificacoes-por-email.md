# ADR-0012 — Notificações por e-mail com registro de envio

- **Status:** Aceito
- **Data:** 2026-12-30
- **RNs relacionadas:** RN-NOT-001 a RN-NOT-007, RN-BKO-025, RN-ASS-024, RN-ASS-031, RN-ASS-032, RN-ASS-042, RN-ASS-052

## Contexto

Todos os e-mails saem hoje na hora, dentro da requisição, sem registro e sem nova tentativa. Se o servidor de e-mail falha, a pessoa vê um erro, embora o convite ou o link já esteja gravado. A fase de assinaturas traz avisos que não podem se perder nem sair duas vezes, como o de fatura gerada (D-093).

## Decisão

1. **Módulo `Notifications`**, schema `notifications`. Outro módulo só usa o contrato `EmailNotices`, para registrar um aviso.
2. **Quem decide é o dono do assunto.** O módulo dono escolhe quando avisar, a quem e com que texto. O `Notifications` só entrega.
3. **Registro na mesma transação.** O aviso é gravado junto com a mudança que o causou. Se a transação desfaz, o aviso não existe.
4. **A tabela é a fila.** A cada 10 segundos, um trabalho na fila `notifications` busca os avisos que venceram, com `SKIP LOCKED`, e envia. O texto não vai para o Redis.
5. **Entrega pelo menos uma vez.** O aviso fica travado durante o envio e é marcado no fim. Uma queda no meio repete o e-mail. A chave única por conta impede registrar o mesmo aviso duas vezes.
6. **Texto só enquanto espera.** Assunto, corpo e nome do destinatário são apagados quando o aviso é enviado ou falha de vez.
7. **E-mail com segredo não passa por aqui.** Link ou código de uso único sai na hora, pelo módulo dono, e nunca fica gravado. A falha volta para quem pediu, e não vira erro.
8. **Isolamento.** A tabela tem `clinic_id` e `tenant_isolation` (ADR-0004). A aplicação e o backoffice só inserem. Ler, marcar e apagar é do papel `odonto_system`, em classes de `config/system-jobs.php`.
9. **Aviso sem conta.** Avisos anteriores à conta (RN-ASS-024 e RN-ASS-032) ficam numa tabela própria, sem `clinic_id`, em que a aplicação só insere. Ela nasce com a etapa que primeiro a usar. Aceitar `clinic_id` nulo na tabela das contas enfraqueceria o ADR-0004.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Cada módulo envia os próprios e-mails, sem registro | Aviso de fatura pode se perder ou se repetir, e ninguém sabe |
| Um trabalho na fila por e-mail, com o texto dentro | O Redis pode perder a fila, e o texto ficaria em mais um lugar |
| `Notifications` ouve eventos dos outros módulos | Os eventos ficam guardados no outbox e teriam de levar nome e e-mail; o módulo teria de conhecer a regra de cada aviso |

## Consequências

- Positivas: nenhum aviso se perde numa falha do servidor de e-mail, e há como saber o que não saiu.
- Negativas: o aviso pode demorar alguns segundos. Numa queda no meio do envio, a pessoa recebe duas vezes.
- WhatsApp e SMS automáticos ficam fora da v1 (D-048). Quando vierem, pedem um ADR novo.
- E-mail devolvido depois de aceito não é detectado na v1: depende do provedor escolhido no deploy (ADR-0014).

## Conformidade

- `RlsCoverageTest` cobre a tabela.
- Testes de integração: uma só gravação por chave, intervalos entre tentativas, texto apagado no fim, limpeza e privilégios de cada papel.

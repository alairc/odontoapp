# ADR-0016 — Backoffice isolado, restrito por senha, IP e 2FA

- **Status:** Aceito
- **Data:** 2026-12-09
- **Decisões do dono do produto:** D-002, D-016, D-017, D-018
- **RNs relacionadas:** RN-BKO-001 a RN-BKO-035, RN-IAM-006

## Contexto

O legado tem um usuário "superusuário" (tipo 9) dentro da própria aplicação, com acesso a todas as clínicas (S-11), e um login automático como usuário 1 no envio de e-mail (S-01). O dono do produto decidiu que **não há admin dentro da plataforma** (D-002): as contas são geridas por um **backoffice separado**, restrito por senha e IP, com **2FA obrigatório** (D-016), sem impersonação (D-018) e sem acesso a dados clínicos.

## Decisão

1. **Endereço, sessão e usuários próprios:** painel Filament em `backoffice.<dominio>` (ADR-0002), guard `backoffice`, tabela `backoffice.operators`, cookie de sessão com prefixo `__Host-` e nome próprio. Sessão da aplicação nunca vale no backoffice, nem o contrário (RN-BKO-001). Sessão expira com 30 min de inatividade e dura no máximo 8 h (RN-BKO-007).
2. **Lista de IPs em duas camadas, com falha fechada** (RN-BKO-002 a RN-BKO-004):
   - **borda:** o site `backoffice.<dominio>` no Caddy só encaminha requisições de `remote_ip` da lista; as demais recebem 404;
   - **aplicação:** middleware `BackofficeIpAllowlist` confere de novo o IP contra `BACKOFFICE_ALLOWED_IPS` (IPs e faixas CIDR). Lista vazia ou ausente → 404 para todos;
   - o IP real vem só de `TRUSTED_PROXIES` explícito (nunca `*`); `X-Forwarded-For` de origem não confiável é ignorado;
   - a lista muda só por deploy (variável de ambiente / cofre), nunca por tela.
3. **Senha e bloqueio:** senha com no mínimo 12 caracteres, fora de listas de senhas vazadas (RN-BKO-005); 5 erros (de senha ou de código) bloqueiam por 15 min, com toda tentativa registrada com IP (RN-BKO-006, RN-BKO-013).
4. **2FA TOTP obrigatório** (RN-BKO-009 a RN-BKO-016):
   - usa o MFA por aplicativo autenticador nativo do Filament onde ele atende às regras; o que faltar é implementado no módulo `Backoffice`;
   - primeiro acesso: senha provisória, troca obrigatória e cadastro do autenticador antes de qualquer tela; a ativação só se conclui com um código válido (RN-BKO-011);
   - 10 códigos de recuperação de uso único, guardados só como hash (RN-BKO-012);
   - **anti-replay**: guarda o último passo de tempo (time-step) aceito por operador e recusa código igual ou anterior (RN-BKO-013);
   - segredo TOTP criptografado com chave própria (`BACKOFFICE_TOTP_KEY`), separada da `APP_KEY` (RN-BKO-015);
   - **confirmação reforçada (step-up)**: ações sensíveis pedem novo código se o último tiver mais de 15 min (RN-BKO-016), checado na Action do Filament **e** no caso de uso.
5. **Operadores só por comando** (RN-BKO-008, RN-BKO-014): `make backoffice-operator` (criar, desativar, redefinir senha) e `make backoffice-operator-reset-2fa`, com auditoria. Não existe rota para isso.
6. **Telas finas:** cada tela é uma `Page` Filament em `src/<Modulo>/Interfaces/Filament/Pages`, alimentada por **consulta da Application** do módulo; Actions chamam casos de uso; erro de domínio vira notificação com o mesmo `code` da API. **Sem Resources nem models Eloquent.**
7. **Sem dados clínicos, por construção** (RN-BKO-027, RN-BKO-028, D-018):
   - as requisições do backoffice usam a conexão com o papel `odonto_backoffice` (ADR-0004), que não tem `GRANT` em `patients`, `clinical`, `scheduling`, `treatment` e `receivables`; o banco recusa a leitura mesmo que um código tente;
   - números de uso (pacientes, armazenamento, usuários) vêm de visões de contagem, sem dado pessoal;
   - **não existe impersonação**: nenhuma rota ou ação cria sessão de usuário da clínica. A leitura assistida autorizada pelo titular (evolução futura da RN-BKO-028) exigirá novo ADR.
8. **Auditoria imutável** (RN-BKO-010): `backoffice.audit_log` só recebe `INSERT`; o papel da aplicação não tem `UPDATE` nem `DELETE` na tabela, e um gatilho recusa alteração. Registra operador, IP, ação, conta afetada, motivo e data/hora.
9. **Conta encerrada** (RN-BKO-031 a RN-BKO-035): a exportação, a guarda e a anonimização rodam como jobs do papel `odonto_system` (ADR-0004), disparados pelo evento de encerramento; o backoffice só dispara e acompanha a situação, sem ver o conteúdo. A extração legal existe só como comando (`make account-legal-extract`).

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Admin dentro da aplicação (papel superusuário) | Proibido pela D-002; é a origem do S-11 |
| Backoffice em `/admin` no mesmo endereço (como na referência) | Impede bloquear por IP na borda sem afetar a aplicação e revela que o painel existe |
| Só lista de IPs na borda | Um erro de configuração do proxy abriria o painel; a checagem na aplicação é a segunda camada |
| Só senha + IP, sem 2FA | IP de escritório e VPN são compartilhados; a D-016 exige 2FA |
| VPN obrigatória em vez de lista de IPs | Mais infraestrutura para operar; pode ser acrescentada depois, sem mudar a aplicação |
| Pacote de painel com Resources Eloquent | Acesso direto às tabelas contornaria casos de uso, auditoria e fronteiras de módulo |
| Impersonação para suporte | Recusada na D-018: exporia dados clínicos e confunde a autoria na auditoria |

## Consequências

- **Positivas:** o painel é invisível fora da lista de IPs; um operador com senha vazada ainda precisa do IP e do autenticador; o banco impede o backoffice de ler prontuário mesmo com bug no código; toda ação fica auditada sem possibilidade de edição.
- **Negativas / custos:** operadores dependem de IP fixo ou VPN; perda de autenticador e códigos exige acesso ao servidor; mudar a lista de IPs exige deploy; mais um endereço com TLS e DNS.
- **Passa a ser obrigatório:** toda tela nova do backoffice usa consulta de Application e caso de uso; toda ação sensível nova entra na lista do step-up; nenhum `GRANT` novo para `odonto_backoffice` em schema com dado de paciente.

## Conformidade

- Feature: IP fora da lista → 404; lista vazia → 404 para todos; `X-Forwarded-For` de proxy não confiável ignorado (RN-BKO-002 a RN-BKO-004).
- Feature: sessão da aplicação não acessa o backoffice e vice-versa (RN-BKO-001); 30 min de inatividade e 8 h absolutas encerram a sessão (RN-BKO-007).
- Feature: sem 2FA ativo não há tela; código reutilizado recusado; código de recuperação de uso único; ação sensível pede novo código após 15 min (RN-BKO-009 a RN-BKO-016).
- Feature: não existe rota para criar operador, redefinir 2FA, extrair dados de conta encerrada nem criar sessão de usuário da clínica (RN-BKO-008, RN-BKO-014, RN-BKO-028, RN-BKO-035).
- Architecture: `Interfaces\Filament` não usa Eloquent, `DB` nem `Infrastructure\Persistence`; o módulo `Backoffice` e as páginas Filament só usam `Contracts` de uma lista permitida, que exclui `Patients`, `ClinicalRecords`, `Scheduling`, `TreatmentPlans` e `Receivables`.
- Integration: o papel `odonto_backoffice` recebe `permission denied` nos schemas com dado de paciente; `UPDATE`/`DELETE` em `backoffice.audit_log` falham.
- Configuração do Caddy versionada com teste de fumaça no staging: IP fora da lista recebe 404 do proxy.

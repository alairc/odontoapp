# ADR-0010 — Prontuário imutável com versões e auditoria

- **Status:** Aceito
- **Data:** 2026-12-23
- **RNs relacionadas:** RN-PRO-004, RN-PRO-005, RN-PRO-007, RN-PRO-012, RN-PRO-023, RN-PRO-033, RN-PRO-046, RN-GER-009

## Contexto

No legado, qualquer usuário edita ou apaga qualquer evolução, a anamnese é sobrescrita a cada salvamento e a receita emitida continua editável. Não se sabe quem mudou o quê. O prontuário é documento legal, guardado por 20 anos (D-019), e é dado pessoal sensível (RN-GER-009).

As regras já decididas pedem: correção da evolução só pelo autor, em 24 h, com versões (D-022); adendo depois disso (D-041); anamnese em versões (RN-PRO-012); documento emitido não se edita (RN-PRO-046); nada se apaga, só se anula com motivo (RN-PRO-005, RN-PRO-023).

## Decisão

1. **Nada clínico é apagado nem sobrescrito.** As tabelas do schema `clinical` não recebem `DELETE` do papel `odonto_app` (o `GRANT` não inclui `DELETE`). Remover é **anular**: o registro ganha `annulled_at`, `annulled_by` e o motivo, e continua visível como anulado.
2. **Correção gera versão.** Corrigir uma evolução guarda o texto e a data anteriores numa tabela de versões (`note_versions`), com quem corrigiu, quando e o motivo. A linha principal tem o conteúdo atual. As versões não recebem `UPDATE` nem `DELETE`.
3. **Janela e autoria no domínio.** O agregado decide se pode corrigir (só o autor, até 24 h depois do registro, pelo `Clock`) e se pode anular (o autor ou o titular). A aplicação não repete essa regra.
4. **Anamnese em versões completas.** Cada preenchimento é uma linha nova; a atual é a mais recente (entrega 2).
5. **Documento emitido é imutável.** Só o rascunho muda; o emitido só é anulado (entrega 4).
6. **Auditoria de leitura e de escrita.** Toda leitura de dados clínicos de um paciente (lista de evoluções, anamnese, exames, documentos) e toda escrita gravam uma linha no `AuditTrail` do Shared, com o usuário, o paciente e a ação. A linha nunca leva o conteúdo clínico (S-10).

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Event sourcing do prontuário | Complexidade alta para o ganho; versões em tabela atendem às regras e às consultas |
| Histórico por trigger no banco | Esconde a regra (autor, 24 h, motivo) fora do domínio e dificulta testar |
| Auditar só escrita | A RN-GER-009 pede leitura também: quem viu o prontuário é informação exigida em incidente de LGPD |

## Consequências

- Positivas: rastro completo de quem viu e mudou o prontuário; regras testáveis no domínio.
- Negativas: a auditoria de leitura cresce rápido; vai precisar de retenção e de índice por paciente.
- Obrigatório: migration do schema `clinical` sem `GRANT DELETE`; todo caso de uso clínico grava auditoria.

## Conformidade

- Teste de integração: o papel `odonto_app` recebe erro de permissão ao tentar `DELETE` numa tabela do schema `clinical`, e ao tentar `UPDATE` ou `DELETE` em `note_versions`.
- Testes de feature: corrigir e anular gravam versão e auditoria; ler a lista de evoluções grava auditoria de leitura sem o texto.
- Testes de unidade do agregado: autor, janela de 24 h (com `FrozenClock`) e anulação.

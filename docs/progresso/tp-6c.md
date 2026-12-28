# TP-6c — Telas da vida do plano aprovado

Janela B, branch `feat/f7-tp-6c-telas-vida-plano`, saída da `feat/fase-5-prontuario` em `3f7de6e` (com a TP-6b). Só front, sobre o back-end da TP-4.

O dono do produto aprovou as telas em 2026-12-27, a partir dos protótipos PlanoTratamento (aba Tratamento) e PlanoAcoes, sem o "Histórico do plano" e sem o campo "Observação do aditivo".

## O que entrou

- **`api-client`:**
  - tipos `AmendedInstallment`, `AmendmentPreview`, `PlanAmendmentRequest` e `PlanCancellationRequest`;
  - rotas `executions` (POST e DELETE), `closure`, `cancellation`, `amendment-preview` e `amendments`.
- **`plans.ts`:** `usePlanAccount` pergunta a conta de novo até ela acompanhar o plano (`accountFollows`, T-310).
- **`PlanTreatment`, a aba Tratamento** (RN-PLA-014, 027, 030):
  - cada item com a situação e as realizações, inclusive as desfeitas, riscadas e com quem desfez;
  - "Marcar realizado", uma unidade por vez, com data e profissional;
  - "Desfazer", que mantém o registro marcado como desfeito;
  - "Encerrar tratamento", com motivo: os itens pendentes são cancelados, o valor e as parcelas ficam.
- **`PlanChanges`:**
  - **Aditivo** (RN-PLA-033):
    - adicionar, editar e remover itens pendentes; o removido aparece riscado, com "Manter";
    - item com unidade realizada só muda a quantidade;
    - prévia do servidor com o valor novo e as parcelas antes e depois;
    - "Parcela nova", com vencimento e forma, quando todas estão pagas.
  - **Cancelamento** (RN-PLA-040, 041):
    - a devolução começa no total pago, e a retenção é a diferença;
    - data e forma (RN-FIN-005) só quando há devolução; motivo da retenção só quando há retenção;
    - motivo do cancelamento sempre obrigatório.
- **`PlanAccountView`:** cartão "Mudanças no plano", com "Alterar itens (aditivo)" e "Cancelar plano", e o aviso "Atualizando as parcelas com a última mudança do plano…".
- **Peças comuns:** `ActionDialog` ganhou `back` (texto do botão de voltar) e `PlanItemDialog` ganhou `addLabel`.
- **Testes:** `PlanLife.test.tsx` (13, novo) e ajuste no teste da aba Tratamento em `PlanAccountView.test.tsx`.

Os botões seguem o `may_execute`, `may_close`, `may_amend` e `may_cancel` do plano.

## Decisões técnicas (T-*)

| ID | Decisão |
|---|---|
| T-310 | **Conta depois de uma mudança:** o `Receivables` recebe o aditivo e o cancelamento por evento (T-291, T-292). Por isso, depois de cada um, a tela pergunta a conta de novo a cada 1,5 s até ela ter o mesmo valor e a mesma situação de cancelamento do plano, e avisa enquanto espera. "Alterar itens (aditivo)" e "Cancelar plano" ficam desabilitados até a conta existir e acompanhar. |
| T-311 | **Aditivo:** a tela manda a lista inteira de itens e pede a prévia a cada mudança. Só confirma depois de uma prévia aceita e com todas as quantidades da tela válidas. Item com unidade realizada só muda a quantidade, nunca abaixo do que foi feito. Item cancelado fica fora da lista enviada. A parcela nova aparece quando todas as parcelas estão pagas, com vencimento padrão hoje e a forma da última parcela. |
| T-312 | **Execução e motivos:** o profissional padrão é o usuário, se for profissional; o colaborador escolhe. A data padrão é hoje, no fuso da clínica. Os motivos de encerramento, cancelamento e retenção vão até 500 caracteres, o limite do servidor. Na janela de cancelamento, o botão de voltar diz "Manter o plano", para não se confundir com "Cancelar plano". |
| T-313 | **Plano encerrado com item feito em parte:** o item mostra "1 de 2 realizados · restante cancelado", sem risco. A contagem da aba inclui os itens cancelados no encerramento, como não realizados; os retirados por aditivo continuam fora. Desfazer uma unidade ali avisa que o tratamento continua encerrado (T-293). |

## Correções encontradas pelos testes e pela revisão

- O campo de quantidade não deixava apagar o número: digitar 2 virava 12. O texto digitado agora fica separado da quantidade válida.
- Com a quantidade inválida na tela (campo vazio, por exemplo), "Confirmar aditivo" continuava habilitado e mandaria a última quantidade válida. Agora fica desabilitado até o campo ser corrigido.
- Conferência no navegador (depois da integração): no plano encerrado, um item com 1 de 2 unidades feitas aparecia riscado, como "Cancelado no encerramento", e a aba dizia "0 de 0 realizados". Corrigido pela T-313 (branch `fix/plano-encerrado-parcial`).

## Como verificar

Rodar `make front-test`, ou só os testes da etapa:

`make front-vitest f="app/src/routes/PlanLife.test.tsx app/src/routes/PlanAccountView.test.tsx"`

Os testes usam respostas simuladas da API. Não há e2e destas telas na suíte; o `make ci` completo é da TP-7.

Em 2026-12-27, um roteiro de navegador fora do repositório percorreu as telas da TP-6b e da TP-6c contra o back-end real, com dados fictícios: aprovação, recebimento parcial, estorno, recibo e plano em PDF, mudança de parcela, execução, aditivo, cancelamento com devolução, encerramento e largura de 390 px. Não cobriu parcela em atraso nem cancelamento de plano sem pagamento.

## O que ficou de fora e por quê

- **"Histórico do plano" do protótipo PlanoAcoes:** o back-end não tem essa linha do tempo; fica como proposta.
- **"Observação do aditivo":** o servidor não guarda esse campo.
- **Lista geral "Planos e contas a receber" e item "Planos" no menu:** são da TP-6d (janela A).
- **"A paciente" nos textos da TP-6b:** a aprovação ("Como a paciente vai pagar?") e o recebimento ("Quanto a paciente está pagando?") supunham o gênero. Trocados depois, a pedido do dono do produto, por "Como será o pagamento?" e "Quanto está sendo pago?" (branch `fix/f7-textos-neutros-plano`).

## Próximo passo

A TP-7 (`make ci` completo da fase 7) depende da TP-6d e da C-5.

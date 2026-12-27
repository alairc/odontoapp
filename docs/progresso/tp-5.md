# TP-5 — PDF do orçamento e recibo do pagamento

Janela B, branch `feat/f7-tp-5-pdf-recibo`, saída da `feat/fase-5-prontuario` em `418955a` (com a TP-2 a TP-4). Só back-end. Os oito pontos sem RN foram levados ao dono do produto, que aceitou as recomendações em 2026-12-27 (D-088).

## Situação

- **Pronta para integrar.**
- No merge, quem integra registra no `PROGRESS.md`:
  - a D-088 na tabela de decisões: "PDF do orçamento e recibo sem RN: condições propostas digitadas na hora de imprimir, sem gravar, divididas como na aprovação, ou "À vista"; plano aprovado imprime as parcelas como estão; responsável com CRO/UF quando houver, sem exigir; recibo com o contratante (razão social ou nome e CNPJ ou CPF), "CPF não informado" sem CPF, responsável legal do menor, valor por extenso, assinado pela clínica, sem CRO; dados da clínica e do paciente da hora; estornado responde `PAYMENT_REVERSED`; imprime quem tem `plans.view`, com auditoria sem conteúdo";
  - as linhas T-243 a T-246, uma linha no histórico e a TP-5 na nota "Integradas".
- PRD-006 ajustado na mesma branch: RN-PLA-022 e RN-FIN-016, marcadas "D-088".

## O que entrou

- **Rotas** (as duas com `plans.view`, `inline` e `no-store`):
  - `GET /treatment-plans/{plan}/pdf`: o PDF do plano. Rascunho e recusado saem como orçamento e aceitam na query as condições propostas, com os mesmos nomes e códigos da prévia das parcelas (`installments_count`, `first_due_date`, `payment_method`). Arquivo `orcamento-AAAA-NNN.pdf` ou `plano-AAAA-NNN.pdf`;
  - `GET /treatment-plans/{plan}/payments/{payment}/receipt`: o recibo. Arquivo `recibo-AAAA-NNN-parcela-N-AAAA-MM-DD.pdf`.
- **Orçamento** (`TreatmentPlans\Application\Plans\PrintQuote`):
  - título "ORÇAMENTO Nº …" ou "PLANO DE TRATAMENTO Nº …";
  - paciente, data do plano, responsável com o CRO/UF quando houver;
  - itens com "Dentes 26, 27 · faces M, O/I", região pelo nome ("Arcada superior", "Sextante 4"), quantidade, valor unitário e total; item cancelado riscado;
  - subtotal, desconto ("Desconto (10%)" ou "Desconto") e valor do plano;
  - condições: as digitadas, divididas pelo `InstallmentSchedules::propose` (centavos na primeira), ou "À vista: R$ X"; plano aprovado, as parcelas da conta (canceladas riscadas);
  - validade só no orçamento; observação; linha da assinatura do paciente;
  - rodapé "{cidade}, {data do plano}".
- **Recibo** (`Receivables\Application\Receipts\PrintReceipt`):
  - "Recebemos de {paciente}, CPF {CPF ou "não informado"}, a quantia de R$ X ({por extenso}), referente ao plano de tratamento nº …, parcela x de y, paga em {data} por {forma}.";
  - menor de 18 anos com responsável legal no cadastro: "Paciente menor de idade. Responsável legal: {nome}, CPF {CPF ou "não informado"}.";
  - assinatura com o nome fantasia e a linha "{razão social} · CNPJ …";
  - rodapé "{cidade}, {data do pagamento}";
  - estornado: `422 PAYMENT_REVERSED`; pagamento de outro plano: `404 PAYMENT_NOT_FOUND`; paciente removido: `404 PLAN_INSTALLMENTS_NOT_FOUND`.
- **Contratos novos:**
  - `ClinicDocumentHeaders::issuer()` (Clinics): o contratante, com `ClinicIssuer` (razão social ou nome, `CNPJ`/`CPF`, documento formatado);
  - `ClinicPatients::receiptPayer()` (Patients): nome, CPF formatado, se é menor no dia e o responsável legal;
  - `PlanAccounts::installments()` (Receivables): as parcelas como estão;
  - `InstallmentSchedules::PAYMENT_METHOD_LABELS`: os nomes das formas de pagamento.
- **Auditoria:** `treatment.plan_printed` (metadados `patient_id` e `status`) e `receivables.receipt_printed` (`plan_id` e `patient_id`), sem conteúdo.
- **Erro novo:** `PAYMENT_REVERSED` em `docs/api/erros.md`. RN-PLA-022 e RN-FIN-016 entraram no `scripts/rn-required.txt`.

## Decisões técnicas (T-*)

| T | Decisão |
|---|---|
| T-243 | `Letterhead`, `PrintedDocument` e `PdfResponse` saíram do ClinicalRecords para o `Shared` (`Application\Documents` e `Interfaces\Http`), porque três módulos imprimem agora. O ClinicalRecords só trocou os `use`. Os documentos novos usam um layout comum do `Shared` (`documents::layout`, com o mesmo cabeçalho, rodapé e escala A5/A4 dos clínicos). Os templates do ClinicalRecords ficaram como estavam. Datas, "R$ 1.234,56" e o valor por extenso ficam em `Shared\Domain\Document\DocumentText`. |
| T-244 | A auditoria do PDF do plano usa o prefixo do módulo, `treatment.plan_printed`, e não `plans.quote_printed` como dizia a proposta: as outras ações do TreatmentPlans já usam `treatment.`. O recibo fica `receivables.receipt_printed`. |
| T-245 | O CPF completo do paciente e do responsável só sai do Patients pelo `receiptPayer`, para o recibo. Quem é menor é decidido no Patients (`BirthDate::isMinorOn`), com o dia da clínica. Os eventos continuam só com o CPF mascarado. |
| T-246 | Plano aprovado cuja conta ainda não abriu (o evento da aprovação não foi entregue) imprime as condições da aprovação ("3 parcelas, PIX, total de R$ X."). Nele, as condições da query são ignoradas. Pagamento de plano cancelado tem recibo: o pagamento existiu e não foi estornado. |

## Como verificar

- `make test f="tests/Feature/TreatmentPlans/QuotePdfHttpTest.php tests/Feature/Receivables/ReceiptPdfHttpTest.php tests/Unit/Shared/Document tests/Unit/TreatmentPlans/QuoteTextsTest.php tests/Integration/Clinics/ClinicDocumentHeadersTest.php tests/Integration/TreatmentPlans"`.
- `tests/Integration/TreatmentPlans/PlanDocumentsRenderTest.php` usa o Gotenberg de verdade: orçamento e recibo cabem numa página em A5 e A4, e 40 itens passam para a próxima página.
- `make lint`, `make stan` e `make rn-coverage` (191 RNs, nenhuma sem teste).
- `make mutate-quick` com os testes da etapa (mais `tests/Integration/Patients/ReceiptPayerTest.php`): 74,85%. Os sobreviventes no código novo são equivalentes:
  - `< 100` contra `<= 100` e `>= 20` contra `>= 19` no `DocumentText`;
  - os `(string)` do `receiptPayer`, porque o PostgreSQL já devolve texto.
- Os outros sobreviventes e os "uncovered" estão em código que já existia (`PdfResponse`, que só mudou de lugar, os métodos antigos do `PostgresClinicPatients` e o logotipo) ou nos arrays constantes.
- Os testes afetados (prontuário, planos, parcelas, pacientes, rotas por permissão, isolamento entre clínicas, arquitetura e Unit): 1.370 verdes antes dos testes da mutação.

## O que ficou de fora

- **Telas** (botão de imprimir, janela das condições propostas, recibo na lista de pagamentos): TP-6b, que ainda precisa do ok dos protótipos.
- **Tipos no `api-client`**: as duas rotas devolvem PDF; entram com as telas, na TP-6b.
- **Contrato com cláusulas**: segue no roadmap (RN-PLA-022).

## Próximo passo

Integrar quando a vaga estiver livre. Depois, a TP-6b, com o ok dos protótipos PlanosLista, PlanoTratamento e PlanoAcoes.

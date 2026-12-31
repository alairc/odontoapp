# PRD-006 — Planos de tratamento e financeiro

Módulos: `TreatmentPlans` (sigla `RN-PLA`) e `Receivables` (sigla `RN-FIN`).

## 1. Como funciona hoje (legado)

### 1.1 Plano

- Criado pelo menu Planos ou pela ficha do paciente ("Novo plano"). Campos: paciente (obrigatório), **responsável** (dentista, obrigatório na tela), data do plano, tipo **Particular/Convênio**, observação (até 300), forma de pagamento, número de parcelas.
- Se quem cria é dentista **sem** o papel `can_change_responsible_plan`, o responsável fica fixo nele mesmo.
- **Procedimentos do plano**: escolhidos num modal com a tabela do tipo (Particular → convênio id 1; Convênio → id 2), agrupados por grupo, com busca. Cada item tem descrição (copiada e editável), valor unitário (copiado e editável) e quantidade (1 a 35).
- **Valor do plano** = Σ (valor × quantidade), **subtraindo** os itens cuja descrição contém "DESCONTO".
- O plano guarda o nome do convênio do último procedimento (`healthinsurance`: "Particular" ou o nome do convênio), usado depois em filtros e relatórios.
- **Formas de pagamento**: 1 Dinheiro, 2 Cartão de crédito, 3 Cartão de débito, 4 Transferência, 5 Cheque, **9 Orçamento**. Com "Orçamento", a seção de parcelas fica escondida: o plano é só uma proposta.
- Status `Aberto`/`Fechado` existe no banco, mas na prática o "aberto" é calculado: valor do plano − soma das parcelas pagas > 0.

### 1.2 Parcelas (montadas no navegador)

- Ao escolher N parcelas, o navegador gera as linhas: valor = (total − já pago) ÷ (parcelas restantes); vencimento = hoje, ou, se a forma for **cartão de crédito**, hoje + i meses (i = 1…N).
- Cada parcela: vencimento, forma de pagamento (pode diferir da do plano), valor, pago (sim/não), data de pagamento, **nota fiscal emitida** (sim/não).
- Editar o valor de uma parcela redistribui a diferença entre as outras não pagas. Parcela paga fica com valor travado.
- Ao marcar como paga: data de pagamento = data informada, senão hoje; **no cartão de crédito, a data de pagamento = data de vencimento**.
- **Regra da diferença**: ao salvar (edição do plano ou registro de pagamentos), se total do plano − Σ parcelas > 0, cria-se automaticamente **uma parcela extra** com a diferença, vencimento hoje, não paga, e o número de parcelas aumenta.
- **Registrar pagamento** (tela do plano): marcar/desmarcar pagas, ajustar data, forma e valor de cada parcela.

### 1.3 Edição, exclusão, permissões

- Edita o plano quem tem `update_plan` ou é o responsável; os demais só mexem nas parcelas.
- Ao editar: itens existentes são atualizados, removidos ou adicionados; o valor é recalculado; **todas as parcelas são apagadas e recriadas** a partir do formulário.
- Exclui quem é o responsável ou tem `delete_plan` (só na tela; o servidor não verifica). As parcelas não são apagadas junto.

### 1.4 Listagem

- Filtros: situação (**em aberto**, **finalizados**, **em atraso**), intervalo de vencimento das parcelas, tipo (Particular/Convênio), busca por nome do paciente ou descrição de procedimento. Mostra valor em aberto e um indicador de atraso. 25 por página.
- **Em atraso** = existe parcela não paga com vencimento antes de hoje.
- Na ficha do paciente: aba **Planos** (em aberto) e aba **Histórico** (planos quitados, com os procedimentos realizados).

## 2. Regras de negócio — Plano de tratamento (`RN-PLA`)

### 2.1 Estrutura

| ID | Regra | Status |
|---|---|---|
| RN-PLA-001 | Plano pertence a um paciente ativo e tem um profissional **responsável** obrigatório. | Mantida (responsável só era obrigatório na tela) |
| RN-PLA-002 | Criar plano exige `plans.create`. Profissional sem `plans.change_responsible` que cria plano fica como responsável; com a permissão, escolhe qualquer profissional ativo (RN-IAM-026). | Mantida + Corrigida |
| RN-PLA-005 | Ver planos, parcelas e as abas Planos/Histórico da ficha exige `plans.view`. | Corrigida (`show_plan` não era verificado) |
| RN-PLA-003 | Plano usa **uma tabela de preço** (Particular ou um convênio), escolhida na criação; a sugestão é a tabela do paciente (RN-PAC-008). Os procedimentos oferecidos são os ativos daquela tabela. | Corrigida (legado: ids fixos 1/2; nome do convênio pego do último item) |
| RN-PLA-004 | Plano tem data, observação (até 1.000 caracteres) e pelo menos 1 item para ser aprovado. | Mantida + Corrigida |
| RN-PLA-006 | Todo plano tem um **número** sequencial por clínica e por ano, no formato `AAAA-NNN` (ano da criação no fuso da clínica), dado na criação do orçamento. O número nunca é reaproveitado, nem o de orçamento descartado. | Nova (D-087; legado: só o `id`) |

### 2.2 Itens e valor

| ID | Regra | Status |
|---|---|---|
| RN-PLA-010 | Item do plano copia do catálogo, no momento da inclusão, a descrição e o valor unitário; ambos podem ser editados no plano sem afetar o catálogo. | Mantida |
| RN-PLA-011 | Quantidade inteira de 1 a 99. Valor unitário ≥ 0. | Mantida + Corrigida (limite de 35 era do `<select>`) |
| RN-PLA-012 | **Valor do plano** = Σ (valor unitário × quantidade) − desconto. O desconto é um campo do plano (em R$ ou %), nunca maior que o subtotal. Em %, o plano guarda o tipo e o número; o valor é recalculado a cada mudança de item, arredondado ao centavo com meio centavo para cima, e congela na aprovação. | Corrigida (legado: desconto por nome "DESCONTO", com divergência entre tela e servidor) (D-087) |
| RN-PLA-013 | Item pode registrar, de forma opcional e **estruturada**, dente(s) pela numeração FDI (11–48 permanentes, 51–85 decíduos), ou região (arcada superior/inferior, sextante, boca toda), e face(s) (M, D, O/I, V, L/P). Dente e face inválidos são recusados (`TOOTH_INVALID`). Os dados estruturados servem de base para o odontograma futuro (RN-PRO-048). | Nova (D-023) |
| RN-PLA-015 | Enquanto rascunho, a tabela de preço do plano pode ser trocada. Os itens já incluídos ficam com o valor copiado (RN-PLA-010); a tela avisa e oferece atualizar os valores pela nova tabela, item a item ou todos. | Nova (D-087) |
| RN-PLA-014 | Cada item de plano aprovado tem situação de execução: pendente, realizado ou cancelado, marcada na tela do plano por quem pode editá-lo (RN-PLA-031). A execução é **por unidade**: cada unidade do item (quantidade, RN-PLA-011) é marcada como realizada com data (não futura) e profissional, e o item mostra "x de y realizadas"; o item fica "realizado" quando todas as unidades estão feitas. Unidade realizada pode ser desfeita, e cada mudança fica no histórico do plano. Na v1 não há ligação automática com a evolução (roadmap). | Nova (D-049) + Ajustada (D-087: execução por unidade) |

### 2.3 Ciclo de vida

```
Rascunho (orçamento) ──aprovar──▶ Aprovado ──(todos itens realizados ou encerrar)──▶ Concluído
      │                              │
      ├──descartar──▶ Descartado     └──cancelar (motivo)──▶ Cancelado
      └──recusar (motivo opcional)──▶ Recusado
```

| ID | Regra | Status |
|---|---|---|
| RN-PLA-020 | Todo plano nasce como **orçamento (rascunho)**; enquanto rascunho, itens e valores são livremente editáveis e não há parcelas. | Corrigida (legado: "Orçamento" era uma forma de pagamento) |
| RN-PLA-021 | **Aprovar** o plano fixa itens e valor e informa as condições de pagamento (número de parcelas, primeiro vencimento, forma de pagamento). A aprovação publica `TreatmentPlanApproved` (V1), que o financeiro usa para gerar as parcelas. | Corrigida |
| RN-PLA-022 | O orçamento pode ser impresso em PDF, no padrão visual da receita (RN-PRO-022): itens, dente/região, valores, desconto, condições de pagamento propostas, validade (padrão 30 dias, editável no orçamento) e linha para a assinatura do paciente no papel. As condições propostas são digitadas na hora de imprimir (número de parcelas, primeiro vencimento e forma), divididas como na aprovação (RN-FIN-001), e não ficam gravadas; sem elas, sai "À vista". Plano aprovado, concluído ou cancelado imprime as parcelas como estão, sem validade. Sai o responsável, com o CRO/UF quando houver (a falta não impede imprimir). Clínica e paciente saem com os dados da hora. Imprime quem tem `plans.view`; a impressão fica na auditoria, sem conteúdo. Contrato com cláusulas fica no roadmap. | Nova (D-049, D-088) |
| RN-PLA-024 | Orçamento **recusado pelo paciente**: a clínica registra a recusa, com motivo opcional. O orçamento sai da lista de planos em aberto, não gera parcelas e fica no histórico da ficha com itens e valores (base para relatórios de conversão). Difere de **descartar**, que é desistência sem recusa (ex.: criado por engano). | Nova (D-049) |
| RN-PLA-023 | "Finalizado/quitado" (aba Histórico) é situação **financeira**, vinda do financeiro; "concluído" é situação **clínica**. As duas aparecem separadas na ficha. | Corrigida |
| RN-PLA-025 | Aprovar o plano e registrar a recusa do paciente: quem pode editá-lo (RN-PLA-031). Descartar o orçamento segue a exclusão de rascunho (RN-PLA-040). A RN-IAM-026 fica como está (D-030). | Nova (D-087) |
| RN-PLA-026 | A validade do orçamento só sai impressa e aparece como etiqueta "vencido" na lista; **não impede aprovar**. Os valores do orçamento não são recalculados pelo catálogo. | Nova (D-087) |
| RN-PLA-027 | O plano aprovado fica **concluído** sozinho quando todos os itens estão realizados ou cancelados. "Encerrar tratamento", com motivo, pelo responsável ou por quem tem `plans.edit_any`, cancela os itens pendentes e conclui o plano. Concluir não mexe nas parcelas (RN-PLA-023). | Nova (D-087) |

### 2.4 Alteração e exclusão

| ID | Regra | Status |
|---|---|---|
| RN-PLA-030 | Alterar itens de plano aprovado gera um **aditivo**: o novo valor é publicado (`TreatmentPlanAmended`) e o financeiro ajusta **só as parcelas não pagas**; parcelas pagas nunca são alteradas nem recriadas. | Corrigida (legado: apagava e recriava todas as parcelas) |
| RN-PLA-033 | O aditivo pode incluir itens, cancelar itens pendentes e mudar quantidade e valor de itens pendentes; unidade realizada não muda. Valor novo **maior**: a diferença se espalha igualmente entre as parcelas não pagas, com os centavos na primeira delas; sem parcela não paga, cria uma nova, com vencimento escolhido. Valor novo **menor**: a diferença sai das parcelas não pagas, da última para a primeira; abaixo do que já foi pago, o aditivo é recusado (`AMENDMENT_BELOW_PAID`) e o caminho é o cancelamento com devolução (RN-PLA-041). Antes de confirmar, a tela mostra as parcelas antes → depois. | Nova (D-087) |
| RN-PLA-031 | Pode editar plano: o responsável ou quem tem `plans.edit_any` (RN-IAM-025). | Mantida |
| RN-PLA-032 | Trocar o responsável exige `plans.change_responsible` e fica na auditoria. | Mantida |
| RN-PLA-040 | Rascunho pode ser excluído pelo responsável ou por quem tem `plans.delete_any`; cancelar plano aprovado segue a mesma permissão. Plano aprovado não é excluído: é **cancelado** com motivo; o financeiro cancela as parcelas em aberto e mantém as pagas. | Corrigida (legado excluía e deixava parcelas soltas) |
| RN-PLA-041 | Cancelar plano com valor pago exige informar, no mesmo passo, quanto é **devolvido** (valor, data, forma) e quanto é **retido** (com motivo obrigatório); a soma é o total pago. Pode devolver tudo, parte ou nada. A data da devolução não é futura, e a forma é uma das da RN-FIN-005. Devolução e retenção ficam no histórico do plano e na auditoria, e a devolução publica `PlanRefundRegistered` (V1). Crédito do paciente para outro plano fica no roadmap. | Nova (D-049) |

## 3. Regras de negócio — Financeiro (`RN-FIN`)

### 3.1 Geração de parcelas

| ID | Regra | Status |
|---|---|---|
| RN-FIN-001 | Ao receber `TreatmentPlanApproved`, gera-se N parcelas cuja soma é **exatamente** o valor do plano; os centavos que sobram da divisão vão para a **primeira** parcela. | Corrigida (legado: float + "parcela de diferença") (D-049) |
| RN-FIN-002 | Vencimentos: a primeira no dia informado (padrão: hoje); as seguintes, mensalmente no mesmo dia (último dia do mês quando o dia não existir). | Corrigida (legado: todas vencendo hoje, salvo cartão de crédito) |
| RN-FIN-003 | Antes de confirmar, o usuário pode editar valor e vencimento de cada parcela; ao mudar o valor de uma, a diferença se redistribui entre as seguintes não pagas; a soma final precisa bater com o valor do plano, senão a aprovação é recusada com `INSTALLMENTS_TOTAL_MISMATCH`. | Mantida (redistribuição) + Corrigida (sem parcela extra automática) |
| RN-FIN-004 | Pode haver uma **entrada** paga no ato (parcela 1 paga na aprovação). | Mantida (parcelas podiam ser marcadas pagas na criação) |
| RN-FIN-005 | Cada parcela tem forma de pagamento prevista (Dinheiro, Cartão de crédito, Cartão de débito, PIX, Transferência, Boleto, Cheque), que pode ser diferente da do plano. Parcela vinda do legado pode ter a forma "Não informada" (RN-MIG-045). | Mantida + Nova (PIX, Boleto) |
| RN-FIN-006 | O plano é aprovado com **1 a 24 parcelas**. | Corrigida (legado: até 12, pelo `<select>`) (D-087) |
| RN-FIN-007 | Depois da aprovação, o vencimento e a forma prevista de uma parcela não paga podem mudar, com `payments.manage` e auditoria; o valor da parcela só muda por aditivo (RN-PLA-033). | Nova (D-087) |

### 3.2 Pagamentos

| ID | Regra | Status |
|---|---|---|
| RN-FIN-009 | Registrar, alterar ou estornar pagamento exige `payments.manage`. | Corrigida (`update_payments_plan` não era verificado) |
| RN-FIN-010 | Registrar pagamento de uma parcela informa: data do pagamento (padrão hoje, não futura e não anterior à aprovação do plano), forma de pagamento e valor recebido. Pagar antes do vencimento é permitido. Exceção: pagamento vindo do legado mantém a data que tem (RN-MIG-044). | Mantida + Corrigida (D-087) |
| RN-FIN-011 | No **cartão de crédito**, a data de pagamento sugerida é a data de vencimento da parcela. | Mantida |
| RN-FIN-012 | Cada parcela tem a marca **nota fiscal emitida** (sim/não), alterável a qualquer momento por quem tem `payments.manage`. | Mantida (corrige o bug B-05) (D-087) |
| RN-FIN-013 | Pagamento parcial: se o valor recebido for menor que o saldo da parcela, ela fica "parcialmente paga" e o saldo continua em aberto na mesma parcela, com o mesmo vencimento (segue em atraso se vencida). Uma parcela pode ter vários pagamentos; valor maior que o saldo é recusado com `PAYMENT_EXCEEDS_BALANCE`. | Nova (D-049) |
| RN-FIN-014 | Estornar um pagamento exige `payments.manage`, motivo obrigatório e fica na auditoria; nunca se apaga o registro do pagamento. O estorno é sempre do pagamento inteiro: para corrigir o valor, estorna-se e registra-se de novo. | Corrigida (legado: desmarcar "pago" apagava a data) (D-087) |
| RN-FIN-015 | Registrar pagamento publica `InstallmentPaid` (V1); estornar publica `InstallmentPaymentReversed`. | Nova |
| RN-FIN-016 | Cada pagamento tem **recibo em PDF**: paciente (nome e CPF), valor, data, forma de pagamento, plano e clínica (nome, CPF ou CNPJ e endereço), com o cabeçalho dos documentos da clínica (RN-PRO-044). Serve para o paciente declarar a despesa no imposto de renda. Pagamento estornado não emite recibo (`PAYMENT_REVERSED`). Sem CPF no cadastro, sai "CPF não informado". Paciente menor de 18 anos com responsável legal no cadastro: sai também o nome e o CPF do responsável. O valor sai também por extenso, com o plano e a parcela ("parcela x de y"). Valor, data, forma e parcela vêm do pagamento; clínica e paciente saem com os dados da hora. Assina a clínica (nome fantasia, mais razão social ou nome e CNPJ ou CPF do contratante), sem CRO; o rodapé traz "{cidade}, {data do pagamento}". Imprime quem tem `plans.view`; a impressão fica na auditoria, sem conteúdo. | Nova (D-087, D-088) |

### 3.3 Situação

| ID | Regra | Status |
|---|---|---|
| RN-FIN-020 | Parcela **em atraso** = não quitada e vencimento anterior a hoje (no fuso da clínica). | Mantida |
| RN-FIN-021 | **Valor em aberto do plano** = valor do plano − Σ pagamentos válidos. Plano **quitado** = valor em aberto ≤ 0. | Mantida |
| RN-FIN-022 | Paciente **inadimplente** = tem ao menos uma parcela em atraso. | Mantida |
| RN-FIN-023 | Lista de planos/contas com filtros: em aberto, quitados, em atraso, intervalo de vencimento (só plano com parcela em aberto no período, D-091) **ou de pagamento**, paciente, nº do plano, tabela (Particular/convênio), dentista responsável, busca por paciente ou procedimento. Os totais da lista respeitam os filtros. | Mantida + Nova (responsável; D-052: pagamento, paciente, nº do plano; D-091: vencimento só em aberto) |

### 3.4 Fora da v1

| ID | Regra | Status |
|---|---|---|
| RN-FIN-030 | A v1 controla só **contas a receber de pacientes**. Despesas, caixa, fluxo de caixa, taxas de cartão e prazo de recebimento (D+30) ficam no roadmap. Os valores registrados são sempre os **brutos**, cobrados do paciente. | Nova (D-049) |

## 4. Critérios de aceite

- CA-PLA-001: itens 2 × R$ 150,00 + 1 × R$ 100,00 com desconto de R$ 50,00 → plano de R$ 350,00.
- CA-PLA-002: alterar plano aprovado com a parcela 1 paga não altera a parcela 1 (valor, data e forma de pagamento preservados).
- CA-PLA-003: excluir plano aprovado responde `PLAN_APPROVED_CANNOT_BE_DELETED`; cancelar com motivo funciona e cancela só as parcelas em aberto.
- CA-PLA-004: item com dente 18 e faces O e M é aceito; dente 19 falha com `TOOTH_INVALID`; item sem dente também é aceito.
- CA-PLA-005: cancelar plano com R$ 411,52 pagos, devolvendo R$ 211,52 e retendo R$ 200,00 sem motivo, falha; com motivo, funciona e registra os dois valores.
- CA-PLA-006: o primeiro orçamento da clínica em 2027 recebe o número `2027-001`; descartado, o seguinte é `2027-002`.
- CA-PLA-007: item "3 × restauração" com duas unidades realizadas mostra "2 de 3 realizadas" e segue pendente; com a terceira, fica realizado; com todos os itens realizados ou cancelados, o plano fica concluído.
- CA-PLA-008: plano de R$ 1.000,00 com R$ 600,00 pagos: aditivo para R$ 500,00 falha com `AMENDMENT_BELOW_PAID`; aditivo para R$ 1.200,00 soma R$ 200,00 às parcelas não pagas, sem mudar as pagas.
- CA-FIN-001: plano de R$ 100,00 em 3 parcelas → R$ 33,34 + R$ 33,33 + R$ 33,33.
- CA-FIN-002: aprovação com parcelas somando R$ 99,99 para plano de R$ 100,00 falha com `INSTALLMENTS_TOTAL_MISMATCH`.
- CA-FIN-003: primeiro vencimento em 31/01 → segundo em 28/02 (ou 29/02) e terceiro em 31/03.
- CA-FIN-004: o mesmo evento `TreatmentPlanApproved` processado duas vezes gera as parcelas uma só vez.
- CA-FIN-005: parcela de R$ 411,52 com pagamento de R$ 200,00 fica parcialmente paga, com saldo R$ 211,52; um segundo pagamento de R$ 211,52 a quita; um de R$ 300,00 falha com `PAYMENT_EXCEEDS_BALANCE`.
- CA-FIN-006: aprovação com 25 parcelas é recusada; com 24, funciona.
- CA-FIN-007: pagamento com data anterior à aprovação do plano é recusado; antes do vencimento, funciona.

## 5. Questões em aberto

- ~~Q-PLA-01~~: respondida pela D-049. Sim: todo plano nasce orçamento e pode ser recusado pelo paciente (RN-PLA-024).
- ~~Q-PLA-02~~: respondida pela D-049. Situação por item, marcada no plano, sem ligação com a evolução na v1 (RN-PLA-014).
- ~~Q-PLA-03~~: respondida pela D-049. Orçamento em PDF com linha para assinatura; contrato no roadmap (RN-PLA-022).
- ~~Q-FIN-01~~: respondida pela D-049. Primeira parcela (RN-FIN-001).
- ~~Q-FIN-02~~: respondida pela D-049. Sim, o saldo fica na parcela (RN-FIN-013).
- ~~Q-FIN-03~~: respondida pela D-049. Devolução e/ou retenção com motivo, no cancelamento (RN-PLA-041).
- ~~Q-FIN-04~~: respondida pela D-049. Só contas a receber na v1 (RN-FIN-030).
- ~~Q-FIN-05~~: respondida pela D-049. Não na v1; valor bruto (RN-FIN-030).

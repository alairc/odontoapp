# PRD-005 — Catálogos: procedimentos, grupos e tabelas de preço

Módulo: `Catalog`. Sigla: `RN-CAT`.

(Modelos de evolução, catálogo de exames e modelos de receita pertencem ao prontuário: ver PRD-004.)

## 1. Como funciona hoje (legado)

- **Convênios** (`healthinsurances`): na prática há dois registros fixos no código: id `1` = "Particular" e id `2` = "Convênio". Ao montar um plano, "Particular" mostra os procedimentos do id 1 e "Convênio" os do id 2. Não há tela de convênios.
- **Grupos de procedimento** (`groups`): CRUD por clínica, nome de 5 a 220 caracteres. Existe também uma lista fixa antiga de grupos no código (`Procedure::groups()`: Endodontia, Prótese, Cirurgia, Ortodontia, Dentística, Preventiva, Radiologia, Consulta odontológica inicial, Dentística Restauradora, Implantodontia, Periodontia, Prevenção, Prótese Dentária, Desconto, Estética orofacial, Laser, Estética, Reembolso Caixa) usada no filtro da lista.
- **Procedimentos**: nome (5 a 150), valor (obrigatório, numérico), código (opcional), convênio (obrigatório), grupo. Lista com filtros por grupo e convênio, 50 por página, **edição de valores em lote** na própria lista. Exclusão lógica.
- "Desconto" e "Reembolso Caixa" são cadastrados **como procedimentos**; o plano subtrai do total qualquer item cujo nome contenha "DESCONTO" (ver PRD-006).
- A "tabela padrão" é a lista de procedimentos de uma clínica real (a conta 1 do legado), criada por migration: 161 procedimentos com os preços dela (90 particulares e 71 do convênio Caixa), 18 grupos com quase-repetidos e 8 serviços que não são odontológicos. Os códigos dos procedimentos da Caixa são códigos TUSS; os dos particulares são internos da clínica.

## 2. Regras de negócio

| ID | Regra | Status |
|---|---|---|
| RN-CAT-001 | Grupo de procedimento: nome único na clínica (sem diferenciar maiúsculas e acentos), de 3 a 100 caracteres. Pode ser renomeado. | Mantida + Corrigida (unicidade; mínimo de 5 impedia "Laser") |
| RN-CAT-002 | Procedimento: nome (5 a 150, único na clínica sem diferenciar maiúsculas e acentos: `PROCEDURE_NAME_TAKEN`), código opcional (até 20 caracteres, único na clínica sem diferenciar maiúsculas, se informado), **código TUSS** opcional (só dígitos, até 10, sem conferência com a tabela oficial e sem unicidade; D-048), grupo obrigatório, ativo/inativo. | Mantida + Corrigida (D-086) |
| RN-CAT-003 | O **preço** do procedimento é definido **por tabela de preço**. Toda clínica tem a tabela "Particular" (não removível) e pode criar uma tabela por convênio. Um procedimento pode ter preço em várias tabelas. O convênio do paciente é escolhido entre essas tabelas (RN-PAC-008). | Corrigida (legado: um procedimento por convênio, duplicado; IDs fixos) (D-046) |
| RN-CAT-004 | Preço ≥ R$ 0,00, em centavos. | Corrigida |
| RN-CAT-005 | Alterar o preço não muda planos já criados (o plano guarda o valor do momento). | Mantida (o item do plano copia o valor) |
| RN-CAT-006 | Procedimento inativo não aparece para novos planos e continua nos planos antigos. | Nova (legado: só exclusão) |
| RN-CAT-007 | Reajuste em lote: aplicar percentual ou editar valores de vários procedimentos de uma tabela de uma vez, com prévia antes de confirmar. Detalhes na RN-CAT-018. | Mantida (edição em lote) + Nova (percentual) |
| RN-CAT-008 | **Desconto deixa de ser procedimento**: passa a ser um campo do plano (PRD-006). Os procedimentos "Desconto" do legado são convertidos na migração. | Corrigida |
| RN-CAT-009 | Excluir procedimento já usado em plano só inativa. | Nova |
| RN-CAT-010 | Todas as listas e buscas do catálogo são restritas à clínica. | Corrigida (legado vazava e usava clínica 1 fixa) |
| RN-CAT-011 | Clínica nova recebe a **lista padrão** de grupos e procedimentos, revisada a partir da do legado, e pode editá-la: 12 grupos (Consulta e diagnóstico, Prevenção, Radiologia, Dentística, Endodontia, Periodontia, Cirurgia, Prótese, Implantodontia, Ortodontia, Estética orofacial, Laser); só procedimentos odontológicos, um por nome, com nome revisado e o código TUSS do legado no campo TUSS (código interno vazio); **sem preço**; e só a tabela Particular. Ficam de fora os grupos Desconto e Reembolso Caixa, os serviços que não são odontológicos e a tabela da Caixa. A lista está no [anexo](PRD-005-anexo-lista-padrao.md) e é revisada pelo dono do produto antes de entrar no código. | Nova (RN-IAM-004) + Ajustada (D-086: o legado trazia preços e convênio de outra clínica) |
| RN-CAT-012 | Na migração, o grupo e o procedimento "Reembolso Caixa" do legado entram como estão, com o procedimento **inativo**: segue nos planos antigos e não aparece nos novos (RN-CAT-006). Se o uso real for descoberto depois, decide-se de novo. | Nova (D-048) |
| RN-CAT-013 | Tabela de preço: nome de 3 a 100 caracteres, único na clínica sem diferenciar maiúsculas e acentos, e situação ativa/inativa; sem limite de quantidade. A Particular pode ser renomeada, mas nunca é inativada nem excluída (`PRICE_TABLE_PROTECTED`). A carteirinha do convênio fica no paciente (RN-PAC-008). | Nova (D-086) |
| RN-CAT-014 | Tabela de convênio só é excluída se nenhum paciente e nenhum plano a usa; senão, só é inativada (`PRICE_TABLE_IN_USE`). Tabela inativa sai da escolha no paciente e no plano novo; quem já a tem continua com ela, marcada como inativa; o plano novo de um paciente com tabela inativa sugere a Particular. | Nova (D-086) |
| RN-CAT-015 | O preço pode faltar em qualquer tabela, inclusive na Particular. "Sem preço" é diferente de R$ 0,00. O plano só oferece os procedimentos **ativos e com preço** na tabela escolhida (RN-PLA-003). Tirar o preço de uma tabela é permitido e não muda planos já criados (RN-CAT-005). | Nova (D-086) |
| RN-CAT-016 | Excluir procedimento é sempre lógico: some das listas, da busca e do plano novo. Quando o `TreatmentPlans` existir, o procedimento usado em plano só é inativado (RN-CAT-009), consultado pelo contrato do plano. Inativar e reativar podem ser feitos a qualquer momento. | Nova (D-086) |
| RN-CAT-017 | Grupo só é excluído vazio, contando os procedimentos inativos (`PROCEDURE_GROUP_NOT_EMPTY`), como os grupos de exame (RN-PRO-020). | Nova (D-086) |
| RN-CAT-018 | Reajuste em lote (RN-CAT-007): uma tabela por vez, sobre os procedimentos com preço nela, filtrados por grupo ou escolhidos um a um; os inativos ficam de fora, salvo se marcados. Percentual de −50% a +100%, com até duas casas decimais; o resultado é arredondado ao centavo, com meio centavo para cima. Na prévia, calculada no servidor, cada linha mostra antes → depois e pode ser trocada à mão. Confirmar grava tudo ou nada; se algum preço mudou desde a prévia, recusa e pede nova prévia. Cada reajuste é uma entrada da auditoria, com a tabela, o percentual e a lista antes → depois. | Nova (D-086) |
| RN-CAT-019 | Busca de procedimentos por nome (sem acento e sem maiúsculas), código ou TUSS; filtros por grupo, tabela e "mostrar inativos". Ordem por grupo e depois por nome. | Nova (D-086) |
| RN-CAT-020 | Ler procedimentos, grupos, tabelas e preços não exige permissão (qualquer usuário da clínica). Toda mudança no catálogo exige `catalog.manage` e fica na auditoria. | Nova (D-086) |

## 3. Contrato oferecido a outros módulos

- `Catalog\Contracts\ProcedureCatalog` (síncrono): buscar procedimentos ativos e com preço numa tabela por nome/grupo, e obter nome, grupo e preço vigente de um procedimento numa tabela. Usado por `TreatmentPlans` ao montar o plano.
- `Catalog\Contracts\PriceTables` (síncrono): listar as tabelas ativas da clínica e dizer se uma tabela existe e está ativa. Usado por `Patients` no convênio do paciente (RN-PAC-008) e por `TreatmentPlans` (RN-PLA-003).
- O `Catalog` consulta quem usa uma tabela (RN-CAT-014) e um procedimento (RN-CAT-016) pelos contratos do `Patients` e, depois, do `TreatmentPlans`.

## 4. Critérios de aceite

- CA-CAT-001: a clínica nova tem a tabela "Particular" e os procedimentos padrão, sem preço; a tentativa de excluí-la ou inativá-la falha com `PRICE_TABLE_PROTECTED`.
- CA-CAT-002: reajustar a tabela em 10% muda os preços futuros e não altera nenhum item de plano existente.
- CA-CAT-003: procedimento inativo não aparece na busca para novo plano.
- CA-CAT-004: procedimento ativo sem preço na tabela do plano não aparece na busca para novo plano; com preço R$ 0,00, aparece.
- CA-CAT-005: reajuste de +10% sobre R$ 33,35 dá R$ 36,69 (36,685 arredondado para cima).
- CA-CAT-006: grupo com um único procedimento, inativo, não é excluído (`PROCEDURE_GROUP_NOT_EMPTY`).
- CA-CAT-007: excluir uma tabela de convênio que um paciente usa falha com `PRICE_TABLE_IN_USE`; inativá-la funciona, e o paciente continua com ela.

## 5. Questões em aberto

- ~~Q-CAT-01~~: respondida pela D-046. Tabelas múltiplas já na v1: uma por convênio, além da Particular (RN-CAT-003).
- ~~Q-CAT-02~~: respondida pela D-048. Uso desconhecido; migra como procedimento inativo (RN-CAT-012).
- ~~Q-CAT-03~~: respondida pela D-048. Campo TUSS opcional, sem validação contra a tabela oficial (RN-CAT-002). Faturamento TISS fica no roadmap.

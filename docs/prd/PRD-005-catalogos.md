# PRD-005 — Catálogos: procedimentos, grupos e tabelas de preço

Módulo: `Catalog`. Sigla: `RN-CAT`.

(Modelos de evolução, catálogo de exames e modelos de receita pertencem ao prontuário: ver PRD-004.)

## 1. Como funciona hoje (legado)

- **Convênios** (`healthinsurances`): na prática há dois registros fixos no código: id `1` = "Particular" e id `2` = "Convênio". Ao montar um plano, "Particular" mostra os procedimentos do id 1 e "Convênio" os do id 2. Não há tela de convênios.
- **Grupos de procedimento** (`groups`): CRUD por clínica, nome de 5 a 220 caracteres. Existe também uma lista fixa antiga de grupos no código (`Procedure::groups()`: Endodontia, Prótese, Cirurgia, Ortodontia, Dentística, Preventiva, Radiologia, Consulta odontológica inicial, Dentística Restauradora, Implantodontia, Periodontia, Prevenção, Prótese Dentária, Desconto, Estética orofacial, Laser, Estética, Reembolso Caixa) usada no filtro da lista.
- **Procedimentos**: nome (5 a 150), valor (obrigatório, numérico), código (opcional), convênio (obrigatório), grupo. Lista com filtros por grupo e convênio, 50 por página, **edição de valores em lote** na própria lista. Exclusão lógica.
- "Desconto" e "Reembolso Caixa" são cadastrados **como procedimentos**; o plano subtrai do total qualquer item cujo nome contenha "DESCONTO" (ver PRD-006).

## 2. Regras de negócio

| ID | Regra | Status |
|---|---|---|
| RN-CAT-001 | Grupo de procedimento: nome único na clínica, de 3 a 100 caracteres. | Mantida + Corrigida (unicidade; mínimo de 5 impedia "Laser") |
| RN-CAT-002 | Procedimento: nome (5 a 150), código opcional (único na clínica, se informado), **código TUSS** opcional (só dígitos, sem conferência com a tabela oficial; D-034), grupo obrigatório, ativo/inativo. | Mantida + Corrigida |
| RN-CAT-003 | O **preço** do procedimento é definido **por tabela de preço**. Toda clínica tem a tabela "Particular" (não removível) e pode criar uma tabela por convênio. Um procedimento pode ter preço em várias tabelas. O convênio do paciente é escolhido entre essas tabelas (RN-PAC-008). | Corrigida (legado: um procedimento por convênio, duplicado; IDs fixos) (D-032) |
| RN-CAT-004 | Preço ≥ R$ 0,00, em centavos. | Corrigida |
| RN-CAT-005 | Alterar o preço não muda planos já criados (o plano guarda o valor do momento). | Mantida (o item do plano copia o valor) |
| RN-CAT-006 | Procedimento inativo não aparece para novos planos e continua nos planos antigos. | Nova (legado: só exclusão) |
| RN-CAT-007 | Reajuste em lote: aplicar percentual ou editar valores de vários procedimentos de uma tabela de uma vez, com prévia antes de confirmar. | Mantida (edição em lote) + Nova (percentual) |
| RN-CAT-008 | **Desconto deixa de ser procedimento**: passa a ser um campo do plano (PRD-006). Os procedimentos "Desconto" do legado são convertidos na migração. | Corrigida |
| RN-CAT-009 | Excluir procedimento já usado em plano só inativa. | Nova |
| RN-CAT-010 | Todas as listas e buscas do catálogo são restritas à clínica. | Corrigida (legado vazava e usava clínica 1 fixa) |
| RN-CAT-011 | Clínica nova recebe uma cópia da tabela padrão de procedimentos e grupos (a do legado), que pode editar. | Nova (RN-IAM-004) |
| RN-CAT-012 | Na migração, o grupo e o procedimento "Reembolso Caixa" do legado entram como estão, com o procedimento **inativo**: segue nos planos antigos e não aparece nos novos (RN-CAT-006). Se o uso real for descoberto depois, decide-se de novo. | Nova (D-034) |

## 3. Contrato oferecido a outros módulos

`Catalog\Contracts\ProcedureCatalog` (síncrono): buscar procedimentos ativos de uma tabela de preço por nome/grupo, e obter nome, grupo e preço vigente de um procedimento numa tabela. Usado por `TreatmentPlans` ao montar o plano.

## 4. Critérios de aceite

- CA-CAT-001: a clínica nova tem a tabela "Particular" com os procedimentos padrão; a tentativa de excluí-la falha com `PRICE_TABLE_PROTECTED`.
- CA-CAT-002: reajustar a tabela em 10% muda os preços futuros e não altera nenhum item de plano existente.
- CA-CAT-003: procedimento inativo não aparece na busca para novo plano.

## 5. Questões em aberto

- ~~Q-CAT-01~~: respondida pela D-032. Tabelas múltiplas já na v1: uma por convênio, além da Particular (RN-CAT-003).
- ~~Q-CAT-02~~: respondida pela D-034. Uso desconhecido; migra como procedimento inativo (RN-CAT-012).
- ~~Q-CAT-03~~: respondida pela D-034. Campo TUSS opcional, sem validação contra a tabela oficial (RN-CAT-002). Faturamento TISS fica no roadmap.

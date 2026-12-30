# Propostas de produto para validar

- **Origem:** pedido do dono do produto em 2026-12-11, junto com a D-050: trazer opiniões sobre sistemas de clínicas odontológicas.
- **Situação:** só propostas. Nada aqui está nas telas nem vira regra antes de uma decisão (D-024).
- **Como decidir:** para cada item, aceitar, recusar ou deixar para depois da v1. Item aceito vira D-* e ajusta o PRD do módulo.

## Agenda e recepção

| # | Proposta | Por quê | Conflito com decisão |
|---|---|---|---|
| P-01 | Visão de vários profissionais lado a lado no dia | A recepção encaixa pacientes olhando todas as cadeiras de uma vez. | Nenhum. **Aprovada (D-053).** |
| P-02 | Remarcar arrastando o atendimento na grade | É o gesto que a recepção espera de uma agenda moderna. A regra de conflito continua a mesma. | Nenhum |
| P-03 | Lista de espera para encaixe | Hoje vira observação solta ("avisar se vagar horário mais cedo"). Com a lista, o sistema mostra quem quer o horário quando alguém cancela. | Nenhum. **Aprovada (D-053).** |
| P-04 | Marca de chegada do paciente (sala de espera) | O dentista vê quem já chegou sem perguntar à recepção. | Mexe nos status da RN-AGE-030; seria uma marca, como o lembrete da D-048, e não um status novo. |
| P-05 | Confirmação de consulta por WhatsApp ou SMS com link | É o recurso que mais reduz faltas nos sistemas do mercado. | D-048: na v1 o lembrete é só uma marca manual. Proposta para depois da v1. Primeiro passo na v1: botão que abre o WhatsApp com o texto pronto (D-093). |

## Paciente e prontuário

| # | Proposta | Por quê | Conflito com decisão |
|---|---|---|---|
| P-06 | Linha do tempo do paciente | Evolução, planos, pagamentos, exames e documentos numa só lista por data. Responde "o que aconteceu com este paciente" em uma tela. | Nenhum. Só junta dados que já existem. **Aprovada (D-053).** |
| P-07 | Busca global (atalho Ctrl+K) | Abre a ficha de qualquer paciente de qualquer tela. | Nenhum. **Aprovada (D-053).** |
| P-08 | Odontograma visual | O dentista marca dente e face clicando no desenho. | D-023: fora da v1. Proposta para a v2, aproveitando o registro estruturado (FDI) que a v1 já guarda. |
| P-09 | Fotos clínicas de antes e depois, por dente | Muito usado em estética e ortodontia. | D-046 tirou a foto do paciente da v1. Fotos clínicas poderiam entrar como tipo de exame, na cota de armazenamento. |

## Planos e financeiro

| # | Proposta | Por quê | Conflito com decisão |
|---|---|---|---|
| P-10 | Orçamento aprovado pelo celular do paciente, por link | O paciente decide em casa, e a clínica não precisa imprimir. | D-045: aceite simples, sem assinatura desenhada. O link seguiria o mesmo aceite simples. |
| P-11 | Indicadores de conversão no painel | Orçamentos apresentados contra aprovados, taxa de faltas e ticket médio por profissional. | PRD-007 define os indicadores; as Q-REL abertas decidem quem vê. **Depois da v1 (D-090).** |

## Experiência geral

| # | Proposta | Por quê | Conflito com decisão |
|---|---|---|---|
| P-12 | Modo escuro | Pedido comum em consultório com pouca luz. Os tokens da D-050 já facilitam. | Identidade visual: fora da v1. |
| P-13 | Layout para tablet no consultório | O dentista consulta a ficha na cadeira. | Identidade visual: "a definir ao prototipar a ficha". |
| P-14 | Relatórios: "gerados recentemente" e filtros salvos | Quem tira o mesmo relatório toda semana (retorno, aniversariantes) repete com um clique. A lista sairia da própria auditoria da RN-REL-025. | Nenhum. Só usa o registro que a RN-REL-025 já pede. **Aprovada (D-051).** |
| P-15 | Painel: "vence nos próximos 7 dias" e comparação com o mês anterior | A recepção vê quem cobrar nesta semana, e o titular vê se o mês vai melhor ou pior que o anterior ("Em novembro: R$ 1.511,52"). | RN-REL-001 lista só os sete indicadores do painel. Seriam dois indicadores novos, financeiros, sujeitos à RN-REL-002 e à Q-REL-02. **Aprovada (D-090, RN-REL-005).** |

## Recomendação

Para a v1, aceitar **P-01, P-03, P-06 e P-07** (aceitas na D-053, em 2026-12-13). Não mudam nenhuma regra decidida, dão a cara moderna que o dono do produto pediu e são baratas de construir sobre o que já está nos PRDs. Deixar P-05, P-08, P-12 e P-13 para depois da v1. Discutir P-04, P-09, P-10 e P-11 junto com os módulos de agenda, prontuário, planos e relatórios.

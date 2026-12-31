# PRD-011 — Migração dos dados do legado

Módulo: `Migration`, temporário. Sigla: `RN-MIG`. Técnica no [ADR-0009](../adr/0009-migracao-de-dados-do-legado.md). Motivos e alternativas de cada regra em [p-10.md](../progresso/p-10.md).

> **D-097 (2026-12-31):** ensaios com conferência e troca num fim de semana, sem usar os dois sistemas ao mesmo tempo. Nada é inventado: o que o legado não registrou fica sem resposta ou vai para o relatório.

## 1. Troca e proteção dos dados

| ID | Regra | Status |
|---|---|---|
| RN-MIG-001 | Migra uma clínica por vez, só as que continuam em uso. A inativa fica na cópia de segurança e pode migrar depois. | Nova (D-097) |
| RN-MIG-002 | Antes da troca há **ensaios**: a rotina roda com uma cópia, a clínica confere o relatório e corrige no legado. A troca só acontece com o relatório aceito. | Nova (D-097) |
| RN-MIG-003 | Na troca, o legado para de aceitar mudanças antes da cópia final. Ele fica **só para consulta por 90 dias**, com acesso restrito, e depois é desligado. A pasta pública de arquivos é fechada na troca. | Nova (D-097) |
| RN-MIG-004 | Dado real só no ambiente protegido do ensaio e da produção. A cópia do ensaio é apagada depois do aceite. | Nova (D-097) |
| RN-MIG-005 | A migração não envia e-mail nem dispara ação automática, menos o e-mail para criar a senha (RN-MIG-013), enviado na troca e nunca no ensaio. | Nova (D-097) |
| RN-MIG-006 | Todo registro mantém a data original do legado. O dia da migração fica só na auditoria. | Nova (D-097) |
| RN-MIG-007 | **Cópia de segurança final** por clínica (banco e arquivos), criptografada, com a chave fora do banco e segunda via em separado. É apagada inteira 20 anos depois do registro clínico mais recente dela. A guarda de alguns pacientes além do próprio prazo depende do aval do advogado. | Nova (D-097) |
| RN-MIG-008 | O **relatório** compara, por clínica, quantidades, primeira e última data clínica e valores ao centavo, e lista cada registro que não entrou ou mudou, com o número antigo e o motivo. Não traz nome, CPF nem conteúdo clínico. Conta que não fecha sem motivo listado impede a troca. | Nova (D-097) |

## 2. Contas e usuários

| ID | Regra | Status |
|---|---|---|
| RN-MIG-010 | A conta é criada no backoffice, com plano e titular. A rotina só preenche conta vazia, e os dados iniciais padrão dão lugar aos da clínica. | Nova (D-097) |
| RN-MIG-011 | Dentista vira Profissional e "Usuário do sistema" vira Colaborador, com as permissões da tabela do PRD-001. Admin (tipo 9) e "Sistema" não migram. Usuário removido entra desativado. | Nova (D-097) |
| RN-MIG-012 | Registro sem autor, ou feito por admin, fica em nome do usuário desativado **"Sistema anterior"**, um por clínica, que não conta no limite do plano. | Nova (D-097) |
| RN-MIG-013 | Senhas não migram: cada pessoa recebe um link para criar a sua. | Nova (D-097) |

## 3. Pacientes e catálogo

| ID | Regra | Status |
|---|---|---|
| RN-MIG-020 | CPF, telefone, CEP ou e-mail inválido fica vazio, com o valor antigo nos registros do sistema anterior (RN-MIG-053). | Nova (D-097) |
| RN-MIG-021 | CPF repetido: os dois pacientes entram, o CPF fica no de atendimento mais recente e o par vai para o relatório. Cadastros nunca são juntados sozinhos. | Nova (D-097) |
| RN-MIG-022 | Observação e CNPJ do paciente, e convênio que não é de nenhuma tabela, vão para os registros do sistema anterior. A idade digitada não migra. | Nova (D-097) |
| RN-MIG-023 | Cada convênio vira uma tabela de preço. Procedimentos de mesmo nome e grupo viram um só, com um preço por tabela, menos quando os códigos diferem. | Nova (D-097) |
| RN-MIG-024 | Item de plano ou exame sem correspondente no catálogo cria um cadastro **inativo** com o nome dele. | Nova (D-097) |

## 4. Agenda

| ID | Regra | Status |
|---|---|---|
| RN-MIG-030 | Agendamento com id até 702 ganha 30 minutos no fim (D-05). Fim vazio ou antes do início vira início mais 30 minutos. | Nova (D-097) |
| RN-MIG-031 | "Lembrete" vira Agendado com a marca "Lembrete feito". Agendado no passado continua Agendado; Confirmado no passado segue a RN-AGE-037. | Nova (D-097) |
| RN-MIG-032 | Dois agendamentos ativos no mesmo horário: no **futuro**, a rotina não continua até a clínica resolver no legado; no **passado**, os dois entram, marcados como migrados. | Nova (D-097), exceção à RN-AGE-010 |
| RN-MIG-033 | A grade começa de segunda a sexta, 08:00 às 19:30, em horários de 30 minutos, com os bloqueios semanais e por data do legado. | Nova (D-097) |

## 5. Planos e financeiro

| ID | Regra | Status |
|---|---|---|
| RN-MIG-040 | Plano com a forma "Orçamento", ou sem parcelas, vira orçamento. Com valor a receber, entra aprovado, com os itens pendentes. Quitado, entra **concluído**, com a nota "Migrado: execução não registrada no sistema anterior". | Nova (D-097) |
| RN-MIG-041 | Nenhum item recebe data ou profissional de realização. | Nova (D-097) |
| RN-MIG-042 | O plano recebe número `AAAA-NNN` pela data de criação, e o número antigo vai para a observação. A data da aprovação é a do plano. | Nova (D-097) |
| RN-MIG-043 | Parcelas que não somam o valor do plano: até **R$ 1,00**, ajusta a última em aberto ou, sem ela, o desconto; acima disso, vai para o relatório e a clínica corrige no legado. A rotina não cria dívida nem perdoa valor. | Nova (D-097) |
| RN-MIG-044 | Parcela paga vira um pagamento inteiro na data registrada, mesmo futura ou anterior ao plano. Sem data, vale o vencimento. | Nova (D-097), exceção à RN-FIN-010 |
| RN-MIG-045 | Parcela sem forma de pagamento usa a do plano; sem as duas, **"Não informada"**, que só a migração grava. | Nova (D-097), exceção à RN-FIN-005 |

## 6. Prontuário

| ID | Regra | Status |
|---|---|---|
| RN-MIG-050 | Evolução mantém autor e datas, e só recebe adendo. O autor pode não ser dentista. Texto acima de 5.000 caracteres continua em adendo; vazio não entra. | Nova (D-097), exceção à RN-PRO-001 |
| RN-MIG-051 | Da anamnese migra só o que foi marcado ou escrito; o "não" do legado fica sem resposta. Sem nada preenchido, o paciente fica "sem anamnese". | Nova (D-097) |
| RN-MIG-052 | A anamnese migrada mostra "Migrada do sistema anterior: confirme com o paciente" e não tem aceite. | Nova (D-097), exceção à RN-PRO-015 |
| RN-MIG-053 | **Registros do sistema anterior:** área da ficha, só para leitura, com receitas e atestados no texto original e os valores que não couberam nos campos novos. Exige `clinical.view`, é auditada, não imprime nem edita, e só aparece quando há conteúdo. | Nova (D-097) |
| RN-MIG-054 | Arquivos de exame são copiados para o armazenamento privado, com tamanho e conteúdo conferidos, e contam no limite do plano. Arquivo ausente, recusado ou acima de 50 MB vai para o relatório. | Nova (D-097) |
| RN-MIG-055 | Paciente excluído entra como excluído. Evolução excluída entra anulada, com o motivo "Excluída no sistema anterior". Solicitação, receita e atestado excluídos entram marcados. | Nova (D-097) |
| RN-MIG-056 | Plano, parcela, agendamento e item de catálogo excluídos, e o `activity_log`, não migram: ficam na cópia de segurança. | Nova (D-097) |

## 7. Critérios de aceite

- CA-MIG-001: importar a mesma clínica duas vezes não duplica nada, e importar a clínica A não grava nada na B.
- CA-MIG-002: um agendamento de id 702 das 09:00 às 09:30 entra das 09:00 às 10:00; um de id 703, com os mesmos horários, continua das 09:00 às 09:30.
- CA-MIG-003: um plano de R$ 1.000,00 com parcelas que somam R$ 999,99 entra ajustado; com R$ 900,00, aparece no relatório e impede a troca.
- CA-MIG-004: uma anamnese só com "diabetes" marcado mostra esse alerta e nenhuma outra resposta.
- CA-MIG-005: o relatório de uma clínica com dados inválidos não contém nome, CPF nem texto clínico.
- CA-MIG-006: durante a importação de ensaio, nenhum e-mail sai.

## 8. O que falta do dono do produto

Necessário antes do ensaio com dados reais, não antes do código:

- clínicas que migram, titular e plano de assinatura de cada uma;
- razão social, CNPJ ou CPF e endereços completos;
- CRO e UF de cada dentista;
- quem extrai a cópia do banco e dos arquivos;
- aval do advogado para a RN-MIG-007.

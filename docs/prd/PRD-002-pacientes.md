# PRD-002 — Pacientes

Módulo: `Patients`. Sigla: `RN-PAC`.

## 1. Como funciona hoje (legado)

- Cadastro completo (menu Pacientes) e **cadastro rápido** a partir do formulário de agendamento (modal), com as mesmas validações.
- Campos: nome, e-mail, celular, telefone, CPF, RG, particular (sim/não), indicação, convênio (texto livre), nº da carteirinha, idade, gênero (M/F), data de nascimento, estado civil (1 Solteiro, 2 Casado), profissão, dentista responsável, CEP, endereço, complemento, número, bairro, UF, cidade, observação.
- Máscaras removidas antes de salvar: celular, telefone, CPF, CNPJ e CEP ficam só com dígitos.
- O CEP preenche endereço via ViaCEP no navegador.
- Lista ordenada do mais recente para o mais antigo, 25 por página, com busca por nome ou e-mail e atalho para WhatsApp Web pelo celular.
- Autocomplete por **nome ou CPF** (a partir de 3 caracteres na agenda), mostrando "Nome - CPF formatado".
- **Ficha do paciente** com abas: Evoluções (padrão), Exames, Planos, Histórico, Dados básicos, Receitas, Anamnese, Agendamentos.
- Ao abrir a ficha, se o paciente não tem anamnese, uma vazia é criada.
- Excluir é lógico; o paciente some da lista e os agendamentos dele deixam de aparecer na agenda.

## 2. Regras de negócio

### 2.1 Cadastro

| ID | Regra | Status |
|---|---|---|
| RN-PAC-001 | Nome obrigatório, de 5 a 150 caracteres. | Mantida |
| RN-PAC-002 | Para cadastrar basta o nome; os demais campos são opcionais (o cadastro rápido na agenda precisa ser rápido). | Mantida |
| RN-PAC-003 | CPF, quando informado, precisa ser válido (dígitos verificadores) e é **único por clínica**; tentar cadastrar CPF repetido informa qual paciente já o usa. | Nova (legado não validava nem impedia duplicata) |
| RN-PAC-004 | Celular e telefone são guardados só com dígitos, no formato brasileiro (DDD + número; celular com 11 dígitos). | Mantida + Corrigida (validação) |
| RN-PAC-005 | CEP guardado só com dígitos (8). O endereço pode ser preenchido automaticamente pelo CEP, mas o usuário pode alterar. | Mantida |
| RN-PAC-006 | A idade é **calculada** a partir da data de nascimento; não é digitada. Data de nascimento não pode ser futura. | Corrigida (legado: idade digitada) |
| RN-PAC-007 | Gênero, opcional: Feminino, Masculino, Outro, Prefere não informar. Estado civil, opcional: Solteiro(a), Casado(a), União estável, Divorciado(a), Viúvo(a). | Corrigida (legado: só M/F e Solteiro/Casado) (D-046) |
| RN-PAC-008 | O paciente é **Particular** ou tem **convênio**; se convênio, guarda a **tabela de preço do convênio** (escolhida entre as tabelas da clínica, PRD-005) e o número da carteirinha (opcional, até 30 caracteres). Só tabelas ativas podem ser escolhidas; tabela inativada depois continua no paciente (RN-CAT-014). Novo plano do paciente abre nessa tabela, e quem cria pode trocar (RN-PLA-003). Entra no módulo `Catalog`, pelo contrato `PriceTables`. | Mantida + Corrigida (legado: texto livre) (D-046, D-086) |
| RN-PAC-009 | O paciente pode ter um **dentista de referência** (profissional da clínica). | Mantida (`responsible_id`) |
| RN-PAC-010 | Campos de texto limitados: e-mail 150, indicação 200, endereço 200, bairro 50, profissão 80, convênio 100, número 10, RG 20. | Mantida (RG ampliado: o legado limitava a 10 e guardava como inteiro) |
| RN-PAC-011 | Quando o paciente é menor de 18 anos (pela data de nascimento), o cadastro mostra os campos do responsável legal: nome, CPF e parentesco. São **opcionais** e não impedem salvar (RN-PAC-002). Menor sem responsável informado mostra na ficha o aviso "Responsável legal não informado". | Nova (D-046) |

### 2.2 Consulta

| ID | Regra | Status |
|---|---|---|
| RN-PAC-020 | Busca por nome (sem diferenciar acento e maiúsculas), CPF (com ou sem máscara), celular ou e-mail, sempre restrita à clínica. | Corrigida (legado vazava entre clínicas) |
| RN-PAC-021 | Autocomplete começa com 3 caracteres e retorna no máximo 10 resultados "Nome — CPF mascarado". | Mantida |
| RN-PAC-022 | A lista padrão vem do mais recente para o mais antigo. | Mantida |
| RN-PAC-023 | A ficha do paciente reúne: dados básicos, evoluções, anamnese, exames, receitas/atestados, planos em aberto, histórico (planos quitados) e histórico de agendamentos. | Mantida |
| RN-PAC-024 | O histórico de agendamentos do paciente mostra todos os agendamentos (inclusive com profissionais removidos), do mais recente para o mais antigo, com status. | Mantida |
| RN-PAC-025 | **Linha do tempo do paciente**: a ficha tem uma aba que junta, numa só lista por data (mais recente primeiro), o que já existe nos outros módulos: agendamentos e status, evoluções e adendos, versões da anamnese, solicitações e resultados de exames, receitas e atestados, planos (criado, aprovado, recusado, cancelado, quitado) e pagamentos. Pode-se filtrar por tipo. Cada item abre a tela dele. Só aparece o que o usuário pode ver: itens clínicos com `clinical.view`, planos com `plans.view`, pagamentos com `plans.view`. A linha do tempo não cria dado novo. | Nova (D-053, P-06) |
| RN-PAC-026 | **Busca global**: de qualquer tela da aplicação, o atalho Ctrl+K (Cmd+K no Mac) ou o botão "Buscar paciente" do menu lateral (no celular, a lupa da barra do topo) abre a busca de pacientes. Usa a mesma busca da RN-PAC-020 e o mesmo limite da RN-PAC-021; escolher um resultado abre a ficha. Paciente excluído não aparece. | Nova (D-053, P-07) |

### 2.3 Exclusão e LGPD

| ID | Regra | Status |
|---|---|---|
| RN-PAC-030 | Excluir paciente é lógico: some das listas, buscas e agenda, mas o prontuário é preservado pelo prazo legal. | Mantida |
| RN-PAC-031 | Não é possível excluir paciente com parcelas em aberto ou agendamentos futuros ativos; o sistema lista o que impede. As parcelas são consultadas pelo contrato do `Receivables`: parcela não quitada barra a remoção (`PATIENT_HAS_OPEN_INSTALLMENTS`), com um motivo por plano. | Nova (D-087: parte das parcelas) |
| RN-PAC-032 | A clínica pode exportar todos os dados de um paciente (cadastro, prontuário, agendamentos, planos, pagamentos) a pedido do titular dos dados. Gera quem tem `patients.manage` e `clinical.view` (o titular da conta tem as duas sempre). Formato: um `.zip` com um PDF legível, os dados em formato aberto (CSV ou JSON) e os arquivos de exame originais. Entrega: download na hora, por quem gerou. Cada exportação fica na auditoria (quem, quando, qual paciente). | Nova (LGPD, D-042) |
| RN-PAC-033 | A anonimização a pedido do titular só ocorre após o prazo de guarda do prontuário; antes disso, o pedido fica registrado e o cadastro é bloqueado para uso. Registra o pedido quem pode exportar (RN-PAC-032). O bloqueio impede agendar, criar plano e emitir receita ou atestado; o prontuário segue consultável e as parcelas em aberto seguem recebíveis. Só o titular da conta desfaz o pedido, com motivo, a pedido do paciente. Registro e desfazimento ficam na auditoria. | Nova (D-019, D-043) |
| RN-PAC-034 | **Prazo de guarda do prontuário: 20 anos contados do último registro clínico do paciente** (evolução, anamnese, exame, receita ou atestado). Cada novo registro reinicia a contagem. Registro anulado conta; rascunho não. Em conta ativa, só elimina o paciente que pediu (RN-PAC-033) e cujo prazo passou; em conta encerrada, vale a RN-BKO-033. O prazo é um parâmetro único do sistema (não da clínica), para que um ajuste jurídico valha para todos sem mudar código. | Nova (D-019) + Ajustada (D-096) — confirmar com assessoria jurídica |

## 3. Eventos de integração (V1)

`PatientRegistered`, `PatientUpdated` (nome, celular, CPF mascarado, data de nascimento), `PatientRemoved`. Consumidos pelos módulos que mantêm projeções locais; os relatórios leem por contrato (ADR-0018).

## 4. Critérios de aceite

- CA-PAC-001: cadastrar paciente só com nome "Ana Maria" funciona; com "Ana" falha com `violations[].code = NAME_TOO_SHORT`.
- CA-PAC-002: CPF `111.111.111-11` falha com `CPF_INVALID`; CPF já usado na mesma clínica falha com `PATIENT_CPF_DUPLICATED`; o mesmo CPF em outra clínica é aceito.
- CA-PAC-003: buscar "joao" encontra "João"; buscar CPF com máscara encontra o paciente.
- CA-PAC-004: paciente excluído não aparece na busca nem na agenda; o prontuário dele continua preservado e consultável pela clínica.
- CA-PAC-005: paciente com último registro clínico há 19 anos e 364 dias não é anonimizado; com 20 anos completos, é. Um registro novo adia a data de anonimização para 20 anos depois dele.
- CA-PAC-006: um usuário sem `clinical.view` abre a linha do tempo de Mariana Lopes e vê agendamentos, planos e pagamentos, mas nenhuma evolução, anamnese, exame ou documento.
- CA-PAC-007: em qualquer tela, Ctrl+K e "mar" listam até 10 pacientes da própria clínica; paciente excluído ou de outra clínica não aparece.

## 5. Questões em aberto

- ~~Q-PAC-01~~: respondida pela D-046. O convênio do paciente vem das tabelas de preço (RN-PAC-008).
- ~~Q-PAC-02~~: respondida pela D-046. Responsável legal opcional, com aviso na ficha (RN-PAC-011).
- ~~Q-PAC-03~~: respondida pela D-046. Lista da RN-PAC-007, campos opcionais.
- ~~Q-PAC-04~~: respondida pela D-019. 20 anos a partir do último registro clínico, como parâmetro do sistema (RN-PAC-034). Ainda vale a confirmação com assessoria jurídica (Lei 13.787/2018 e normas do CFO).
- ~~Q-PAC-05~~: respondida pela D-046. Sem foto na v1: a ficha mostra as iniciais. A foto fica no roadmap (dado sensível na LGPD e custo de armazenamento).

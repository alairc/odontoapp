# PRD-004 — Prontuário clínico

Módulo: `ClinicalRecords`. Sigla: `RN-PRO`.

Cobre: evoluções, anamnese (inclusive preenchida pelo paciente), solicitação de exames e arquivos de resultado, receitas e atestados, e os modelos usados para gerá-los (modelos de evolução, catálogo de exames, modelos de receita).

> Tudo neste PRD é **dado pessoal sensível** (RN-GER-009). Vale a regra geral: acesso só por usuários da própria clínica com `clinical.view` (ler), `clinical.write` (registrar) e `clinical.documents` (emitir receitas e atestados). Essas permissões são concedidas a todos por padrão e podem ser retiradas (PRD-001 §2.3). Também valem auditoria de leitura e escrita, e preservação pelo prazo legal.

## 1. Evoluções

### 1.1 Hoje

- Aba padrão da ficha do paciente. Cada evolução tem data (padrão: hoje, editável), descrição (até 500 caracteres) e o usuário que registrou.
- Ao criar, o usuário pode marcar **modelos de evolução** (frases prontas agrupadas por categoria: Cirurgia, Clínica geral e Prevenção, Consulta odontológica inicial, Dentística, Endodontia, …); cada um vira uma linha adicionada ao fim da descrição.
- Ordenadas por data e depois por criação, da mais recente para a mais antiga.
- Qualquer usuário edita data e texto ou exclui (lógico) qualquer evolução.

### 1.2 Regras

| ID | Regra | Status |
|---|---|---|
| RN-PRO-001 | Evolução tem data do atendimento (não futura), texto obrigatório e autor (o usuário logado). Só usuário do tipo profissional, com `clinical.write`, registra evolução; o adendo segue a RN-PRO-007. Exceção: evolução vinda do legado (RN-MIG-050). | Mantida + Corrigida (texto obrigatório; data não futura; só profissional, D-073) |
| RN-PRO-002 | Texto de até 5.000 caracteres. Vale também para o adendo. | Corrigida (500 era pouco; textos montados com modelos estouravam) (D-045) |
| RN-PRO-003 | Modelos de evolução (categoria → frases) são da clínica, editáveis por quem tem `catalog.manage`, e podem ser combinados com texto livre. Conta nova já começa com o conjunto padrão de modelos do legado, editável como qualquer outro (D-080). | Mantida + Nova (CRUD; no legado só via banco) |
| RN-PRO-004 | Evolução pode ser corrigida **só pelo autor** e **só até 24 h** após o registro; cada correção gera nova versão, e as anteriores continuam consultáveis, com data e motivo da correção. A janela de 24 h é contada pelo `Clock` a partir do registro, não da data do atendimento. | Corrigida (D-022) |
| RN-PRO-005 | Evolução não é apagada: pode ser **anulada** pelo autor ou pelo titular da conta, com motivo obrigatório; continua visível como "anulada". | Corrigida |
| RN-PRO-007 | Depois das 24 h, a evolução fica **imutável**; complementar ou corrigir só por **adendo**: texto novo, ligado à evolução original, com data e autor próprios (qualquer usuário com `clinical.write`), mostrado logo abaixo dela. O adendo pode ser registrado a qualquer momento, também nas primeiras 24 h e por quem não é o autor da evolução. Adendo também não se edita depois de 24 h e pode ser anulado como a evolução (RN-PRO-005). | Nova (D-022, D-041) |
| RN-PRO-006 | A evolução pode ser vinculada ao agendamento que a originou (opcional). | Nova |

## 2. Anamnese

### 2.1 Hoje

- Uma anamnese por paciente, criada vazia ao abrir a ficha. Mostra "Atualizado em".
- Questionário (campos texto, sim/não e listas):
  - **Estado de saúde geral**: 1. Está em tratamento médico atualmente? 2. Está tomando algum medicamento? 3. Tem alergia a algum produto? 4. Doenças (marcar): problemas cardíacos, diabetes, hipoglicemia, câncer, febre reumática, sangramento abundante ou prolongado, hepatite A/B/C, tuberculose, enfisema, asma/bronquite, hemofilia, sífilis, HIV, gastrite, úlcera, epilepsia, desmaios, convulsões; condições gerais (texto). 5. Pressão arterial (alta/baixa/normal). 6. Está grávida ou suspeita estar? 7. Condições ósseas (câncer nos ossos, metástases ósseas, mieloma múltiplo, hipercalcemia maligna, osteogênese imperfeita, osteopenia com suplementação, osteoporose, doença de Paget, artrite reumatoide). 7.1. Já usou: Actonel, Alendil, Aredia, Zometa (bisfosfonatos).
  - **Estado de saúde bucal**: 1. Fumante? 2. Range ou aperta os dentes? 3. Dores na cabeça, pescoço ou face? 4. Sangramento gengival? 5. Já teve reação a anestésico odontológico? Qual? 6. Última visita ao dentista.
- **Link para o paciente preencher online**: gerado na aba Anamnese, válido por 1 hora; abre o mesmo formulário sem login. (Hoje o salvamento por esse link está quebrado: ver B-01.)
- Salvar sobrescreve tudo.

### 2.2 Regras

| ID | Regra | Status |
|---|---|---|
| RN-PRO-010 | O questionário de anamnese é o descrito acima, versionado (versão do modelo do questionário guardada em cada resposta), para permitir evoluir as perguntas sem perder respostas antigas. | Mantida (perguntas) + Nova (versão do questionário) |
| RN-PRO-011 | Respostas de risco (cardiopatia, diabetes, hemofilia, sangramento prolongado, gravidez, uso de bisfosfonatos, reação a anestésico, alergias) geram **alertas** visíveis no topo da ficha e no agendamento do paciente: na agenda, um ícone no cartão e a lista no painel de detalhes. | Nova (D-076) |
| RN-PRO-012 | Cada preenchimento é uma **nova versão** da anamnese, com data, origem (clínica ou paciente) e quem preencheu; a ficha mostra a mais recente e o histórico. | Corrigida (legado sobrescrevia) |
| RN-PRO-013 | A anamnese não é criada ao abrir a ficha; o paciente simplesmente aparece como "sem anamnese". | Corrigida |
| RN-PRO-014 | A anamnese preenchida pelo paciente vale na hora: vira a versão atual e gera os alertas (RN-PRO-011). Ela fica marcada como "não revisada" até um profissional com `clinical.write` confirmar; a revisão registra quem e quando, e não muda as respostas. | Nova (D-045) |
| RN-PRO-015 | Cada versão da anamnese guarda o **aceite** do paciente (declaração de que as informações são verdadeiras), com data, hora e origem. Pelo link, o próprio paciente marca o aceite, obrigatório para enviar. Na clínica, quem preenche registra que o paciente declarou. Sem assinatura desenhada na v1. Exceção: anamnese vinda do legado, sem aceite (RN-MIG-052). | Nova (D-045) |
| RN-PRO-016 | **Link de anamnese online**: token opaco, aleatório, de **uso único**, ligado a paciente e clínica, válido por 72 horas (configuração do sistema, sem tela para a clínica na v1), que pode ser revogado. O link mostra só o primeiro nome do paciente. A página do link é uma rota pública do app, com limite de tentativas. | Corrigida (legado: JWT de 1 h com segredo fixo, reutilizável) (D-077) |
| RN-PRO-017 | Ao enviar pelo link, a resposta é salva como nova versão (RN-PRO-012) e o link expira. Link expirado ou usado mostra "Este link expirou" sem revelar dados. | Corrigida (legado não salvava) |
| RN-PRO-018 | O link pode ser enviado por e-mail ou copiado para WhatsApp. Se o e-mail não sair, o link vale e a tela pede para copiar ou abrir no WhatsApp (RN-NOT-006). | Nova (legado: só abria em nova aba) |

## 3. Exames

### 3.1 Hoje

- **Catálogo de exames**: grupos de exame e exames (nome de 5 a 200 caracteres, grupo obrigatório, ativo/inativo), editados em lote na tela.
- **Solicitação ao paciente**: marcam-se exames do catálogo e escreve-se uma observação; o sistema grava a data/hora e os nomes dos exames separados por vírgula.
- **Resultados**: na solicitação, sobem-se vários arquivos: imagens (JPEG, PNG, HEIC — comprimidas no navegador com qualidade 30%), PDF e DICOM. Arquivo pode ser removido.
- Excluir a solicitação é lógico.

### 3.2 Regras

| ID | Regra | Status |
|---|---|---|
| RN-PRO-020 | Catálogo de exames da clínica em grupos; exame tem nome (5 a 200) e pode ser inativado (some das novas solicitações, continua nas antigas). | Mantida |
| RN-PRO-021 | Solicitação de exames tem: profissional solicitante (um profissional da clínica; vem preenchido com o usuário logado quando ele é profissional), data, lista de exames (pelo menos 1, com o nome copiado no momento da solicitação) e observação. Imprimir exige CRO do solicitante (RN-PRO-044). | Mantida + Corrigida (solicitante e mínimo de 1) (D-074) |
| RN-PRO-022 | A solicitação pode ser **impressa** (PDF) para entregar ao paciente, com o mesmo cabeçalho, rodapé e formato (A5 ou A4) da receita (RN-PRO-044, RN-PRO-045). Imprime quem tem `clinical.view`; o CRO/UF do solicitante é lido na hora (sem CRO, `PROFESSIONAL_LICENSE_REQUIRED`). Sai: paciente, data da solicitação, exames na ordem marcada, observação, solicitante com CRO/UF, espaço para assinatura e "{cidade}, {data}". Solicitação anulada não imprime. | Nova (D-045, D-085) |
| RN-PRO-023 | Solicitação só é anulada (com motivo), nunca apagada, se já tiver resultado anexado. | Corrigida |

### 3.3 Arquivos de resultado

| ID | Regra | Status |
|---|---|---|
| RN-PRO-030 | Arquivos ficam em armazenamento **privado**; o download é por link assinado e temporário (5 minutos), gerado só para usuários da clínica dona do arquivo que tenham `clinical.view`. | Corrigida (legado: pasta pública) |
| RN-PRO-031 | Tipos aceitos: JPEG, PNG, HEIC, PDF e DICOM, verificados pelo conteúdo do arquivo (não só pela extensão). Tamanho máximo por arquivo: 50 MB (DICOM costuma ser grande). A cota total é um limite de cada plano de assinatura (RN-PRO-034). | Mantida (tipos) + Nova (verificação e limite) (D-045) |
| RN-PRO-032 | O original é guardado sem perda; a compressão no navegador é opcional e serve só para gerar miniatura/visualização. Miniatura só de JPEG e PNG; HEIC, DICOM e PDF aparecem com ícone e botão de baixar, sem visualizador DICOM na v1 (D-078). | Corrigida (legado guardava só a versão com 30% de qualidade, o que pode prejudicar diagnóstico) |
| RN-PRO-033 | Remover um arquivo é lógico e auditado; o objeto físico só é apagado após o prazo de guarda. | Corrigida |
| RN-PRO-034 | Cada clínica tem uma cota de armazenamento para exames conforme o plano de assinatura (RN-ASS-004, RN-ASS-009); ao atingi-la, novos uploads são recusados com `PLAN_LIMIT_REACHED`. Até o módulo de assinaturas existir, vale um limite padrão de 5 GB por clínica, configuração do sistema (D-072). | Nova (D-006, D-072) |

## 4. Receitas e atestados

### 4.1 Hoje

- **Modelos de receita** (catálogo): nome (5 a 150), tipo de uso (Uso interno / Uso externo), concentração, posologia (dosagem), apresentação e descrição.
- **Emitir para o paciente**: marcam-se modelos; para cada um o sistema monta o texto `Nome Concentração - Apresentação` + quebra de linha + `Descrição`. A observação digitada vai ao fim. O "tipo" da receita fica igual ao do último modelo marcado. Data = hoje; responsável = usuário logado.
- **Atestado**: é um modelo especial chamado "Atestado". Se marcado, gera o texto: *"Atesto para fins trabalhistas que {nome do paciente} esteve em meu consultório hoje, {dd/mm/aaaa}, para tratamento dentário. A(o) paciente deverá ficar em repouso no dia de hoje."* e o tipo vira "Atestado".
- O texto gerado pode ser editado depois.
- **Impressão em PDF A5 retrato**: título "ATESTADO" ou "Paciente: {nome}", o tipo ("Uso interno:"), e o texto.

### 4.2 Regras

| ID | Regra | Status |
|---|---|---|
| RN-PRO-040 | Modelo de receita: nome (5 a 150, único na clínica sem diferenciar maiúsculas e acentos), tipo de uso (Interno/Externo), concentração e apresentação (até 250), posologia e descrição (até 1.000). Muda com `catalog.manage` e se apaga de verdade (o item da receita é cópia). Conta nova começa sem modelos; na migração, o modelo "Atestado" do legado é descartado (RN-PRO-041). | Mantida + Nova (D-085) |
| RN-PRO-041 | Receita e atestado são **documentos diferentes**: o atestado deixa de ser "um modelo de receita com nome Atestado". | Corrigida |
| RN-PRO-042 | **Receita**: lista de 1 a 30 itens (cada um copiado de um modelo ou escrito sem modelo, e editável: medicamento, concentração, apresentação, posologia, uso Interno/Externo), agrupados por tipo de uso, mais orientações gerais (opcionais, até 2.000). Ao copiar, medicamento = nome do modelo e a descrição entra na posologia, numa linha abaixo. Os itens de uso interno e externo aparecem em seções separadas. | Corrigida (legado: um tipo só, o do último item) (D-085) |
| RN-PRO-043 | **Atestado**: data do atendimento (não futura), horário (opcional, início e fim juntos), dias de afastamento (0 a 90; 0 = só o dia), finalidade (trabalhistas, padrão; escolares; ou outra, com texto até 100) e CID (opcional, conferido só no formato, ex.: `K08.1`). Com CID, a caixa "O paciente autorizou a inclusão do CID" é obrigatória e guarda quem marcou e quando; o PDF traz "Autorizo a inclusão do CID neste atestado" com espaço para a assinatura do paciente. Texto, sem edição à mão: "Atesto, para fins {finalidade}, que {paciente} esteve em meu consultório em {data}[, das {início} às {fim}], para tratamento odontológico. {afastamento}[ CID: {código}.]"; afastamento 0: "O(a) paciente deverá ficar em repouso no dia {data}."; N ≥ 1: "O(a) paciente deverá ficar afastado(a) de suas atividades por {N} dia(s), a partir de {data}." | Mantida (texto) + Nova (campos) (D-085) |
| RN-PRO-044 | Todo documento emitido traz: dados da clínica (nome fantasia, endereço comercial, telefone comercial, logotipo), nome do paciente, data, nome do profissional e **CRO/UF**, espaço para assinatura e "{cidade}, {data}", com a cidade do endereço comercial e a data do documento (não a da impressão). Profissional sem CRO não emite. O logotipo é enviado em Dados da clínica (D-075). | Nova (D-085) |
| RN-PRO-045 | Impressão em A5 retrato (padrão do legado) ou A4, escolhida pela clínica em Dados da clínica (cartão "Impressão de documentos", só o titular; começa em A5). Vale para receita, atestado e solicitação de exame, e é aplicada na hora de gerar o PDF. | Mantida + Nova (D-085) |
| RN-PRO-046 | Documento emitido não é editado: para corrigir, anula-se (com motivo) e emite-se outro. Um rascunho pode ser editado livremente antes de "emitir". O profissional do documento é escolhido entre os profissionais ativos e vem preenchido com o usuário quando ele é profissional. Rascunho: criado, editado e excluído (lógico, auditado, sem motivo) por qualquer usuário com `clinical.documents`. Emitir: só o profissional do documento, com `clinical.documents` e CRO/UF. Anular: o profissional do documento ou o titular. Ler: `clinical.view`. Rascunho e anulado não imprimem (o rascunho tem prévia na tela). | Corrigida (legado: editável sempre) (D-085) |
| RN-PRO-047 | Assinatura digital ICP-Brasil e receita de controle especial. Na v1, os documentos saem para assinar à mão. | Fora da v1; no roadmap, com PRD próprio (D-045) |
| RN-PRO-048 | **Odontograma** (desenho da arcada com situação de cada dente e face). Na v1, dente e face ficam registrados nos itens do plano de tratamento (RN-PLA-013), já no formato que o odontograma vai usar. | Fora da v1 (D-023) |
| RN-PRO-049 | Ao **emitir**, o documento grava o que imprime: nome do paciente, nome e CRO/UF do profissional, nome fantasia, endereço comercial (com a cidade), telefone e a data. Reimprimir dá o mesmo papel, mesmo que esses dados mudem depois. O logotipo e o formato A5/A4 seguem os atuais. A solicitação de exame, que não tem "emitir", imprime com os dados da hora (RN-PRO-022). | Nova (D-085) |

## 5. Critérios de aceite

- CA-PRO-001: a anamnese salva duas vezes gera duas versões; a ficha mostra a mais recente e lista o histórico.
- CA-PRO-002: o link de anamnese usado uma vez responde `ANAMNESIS_LINK_EXPIRED` na segunda tentativa.
- CA-PRO-003: a URL de um arquivo de exame sem assinatura válida responde 403; a assinatura expira em 5 minutos.
- CA-PRO-004: a receita com 1 item de uso interno e 1 de uso externo imprime duas seções.
- CA-PRO-005: o profissional sem CRO recebe `PROFESSIONAL_LICENSE_REQUIRED` ao emitir receita ou atestado.
- CA-PRO-006: editar evolução de outro autor responde `CLINICAL_NOTE_EDIT_NOT_ALLOWED`; após 24 h, nem o autor edita (`CLINICAL_NOTE_LOCKED`), mas consegue registrar um adendo, que aparece abaixo da evolução com data e autor próprios.

## 6. Questões em aberto

- ~~Q-PRO-01~~: respondida pela D-045. 5.000 caracteres (RN-PRO-002).
- ~~Q-PRO-02~~: respondida pela D-022. Correção só pelo autor, por 24 h, com histórico; depois, só adendo (RN-PRO-004, RN-PRO-007).
- ~~Q-PRO-03~~: respondida pela D-045. Vale na hora, marcada "não revisada" até um profissional confirmar (RN-PRO-014).
- ~~Q-PRO-04~~: respondida pela D-045. Aceite simples, sem assinatura desenhada (RN-PRO-015).
- ~~Q-PRO-05~~: respondida pela D-045. Sim, em PDF como a receita (RN-PRO-022).
- ~~Q-PRO-06~~: respondida pela D-045. 50 MB por arquivo; a cota é limite do plano de assinatura (RN-PRO-031, RN-PRO-034).
- ~~Q-PRO-07~~: respondida pela D-045. Depois da v1, no roadmap (RN-PRO-047).
- ~~Q-PRO-08~~: respondida pela D-023. Odontograma fica para depois da v1; dente e face entram estruturados nos itens do plano (RN-PRO-048, RN-PLA-013).

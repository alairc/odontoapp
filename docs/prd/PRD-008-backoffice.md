# PRD-008 — Backoffice de gestão de contas

Área: `Backoffice` (telas finas em Filament, consumindo casos de uso de `Clinics`, `IdentityAccess` e, no futuro, `Subscriptions`). Sigla: `RN-BKO`.

> **Decisão do dono do produto (2026-12-09):** não haverá admin dentro da plataforma. As contas das clínicas são geridas por um backoffice à parte, acessível só por senha **e** a partir de IPs autorizados.
>
> **D-016 (Q-BKO-02, 2026-12-09):** **2FA obrigatório** para todos os operadores. O acesso exige três barreiras: IP autorizado, senha e segundo fator.
>
> **D-096 (2026-12-31):** encerramento de conta: desfazer em 7 dias, aviso de 30 dias quando o titular não pediu, pacote mesmo com dívida e guarda em arquivos criptografados fora do banco ([P-9](../progresso/p-9.md), [ADR-0011](../adr/0011-dados-pessoais-por-modulo-exportacao-guarda-e-eliminacao.md)).

## 1. Objetivo

Dar à equipe que opera o OdontoApp um lugar para criar e administrar as contas das clínicas, **sem** acesso aos dados de pacientes e sem qualquer porta de entrada pela aplicação das clínicas.

## 2. Quem usa

**Operador do backoffice**: pessoa da equipe do OdontoApp. Não é usuário de nenhuma clínica, e um usuário de clínica não vira operador.

## 3. Regras de acesso

| ID | Regra | Status |
|---|---|---|
| RN-BKO-001 | O backoffice roda num **endereço próprio** (subdomínio separado), com sessão, cookie e tabela de usuários próprios (operadores). Uma sessão da aplicação das clínicas nunca vale no backoffice, nem o contrário. | Nova |
| RN-BKO-002 | Só aceita requisições de **IPs ou faixas autorizados** (lista de permissões). A verificação é feita na borda (proxy) **e** na aplicação. Requisição de IP não autorizado recebe 404, sem revelar que o backoffice existe. | Nova |
| RN-BKO-003 | A lista de IPs autorizados é configuração de infraestrutura (variável de ambiente / cofre), alterada só por deploy, e não por tela. Lista vazia = ninguém entra (falha fechada). | Nova |
| RN-BKO-004 | O IP considerado é o IP real do cliente, lido só de proxies confiáveis declarados (nunca de um cabeçalho `X-Forwarded-For` arbitrário). | Nova |
| RN-BKO-005 | Login por e-mail e **senha forte** (mínimo 12 caracteres, fora de listas de senhas vazadas). | Nova |
| RN-BKO-006 | 5 tentativas erradas bloqueiam o operador por 15 minutos; todas as tentativas (com IP) ficam registradas. | Nova |
| RN-BKO-007 | Sessão expira após 30 minutos de inatividade e dura no máximo 8 horas. | Nova |
| RN-BKO-008 | Operadores são criados, desativados e têm a senha redefinida **só por comando de linha** no servidor (`make backoffice-operator`), nunca por tela ou rota pública. | Nova |
| RN-BKO-009 | **2FA obrigatório**: todo login de operador exige, depois da senha, um código TOTP (app autenticador, código de 6 dígitos, janela de 30 s). Sem 2FA configurado, o operador não acessa nenhuma tela. | Nova (D-016) |
| RN-BKO-011 | **Ativação do 2FA**: o operador criado por comando (RN-BKO-008) recebe uma senha provisória; no primeiro login, é obrigado a trocar a senha e cadastrar o autenticador (QR code) antes de qualquer outra coisa. A ativação só se conclui com um código válido. | Nova (D-016) |
| RN-BKO-012 | Ao ativar o 2FA, o operador recebe **10 códigos de recuperação** de uso único, mostrados uma só vez. O sistema guarda só o hash deles. | Nova (D-016) |
| RN-BKO-013 | Um código TOTP não pode ser reutilizado dentro da mesma janela (proteção contra replay). Erros de código contam para o bloqueio da RN-BKO-006. | Nova (D-016) |
| RN-BKO-014 | Perda do autenticador e dos códigos de recuperação: o 2FA só é **redefinido por comando de linha** no servidor (`make backoffice-operator-reset-2fa`), com registro na auditoria. No próximo login, o operador cadastra um novo autenticador. Não há redefinição por tela ou por e-mail. | Nova (D-016) |
| RN-BKO-015 | O segredo TOTP é guardado **criptografado** no banco, com chave fora do banco (variável de ambiente / cofre). | Nova (D-016) |
| RN-BKO-016 | Ações sensíveis pedem **novo código 2FA** mesmo com a sessão ativa, se o último código tiver mais de 15 minutos: encerrar conta ou desfazer o encerramento, enviar o pacote a outro e-mail, trocar titular, alterar CPF/CNPJ, cancelar fatura ou estornar pagamento, criar ou alterar plano de assinatura. | Nova (D-016) + Ajustada (D-096) |
| RN-BKO-010 | Toda ação do operador fica na auditoria: operador, IP, ação, conta afetada, motivo (quando exigido), data/hora. A auditoria do backoffice não pode ser editada nem apagada pela interface. | Nova |

## 4. Funcionalidades

| ID | Regra | Status |
|---|---|---|
| RN-BKO-019 | **Aprovar ou recusar** os cadastros feitos pelo site, e gerir os **planos de assinatura** (criar, editar, versionar, desativar) e as trocas de plano pedidas pelas clínicas. Regras no [PRD-009](PRD-009-assinaturas.md). | Nova (D-005) |
| RN-BKO-020 | **Criar conta**: dados da clínica (RN-IAM-002), plano de assinatura, nome e e-mail do titular. A conta já nasce aprovada por quem criou; o titular recebe convite para definir a senha (RN-ASS-025). | Nova |
| RN-BKO-021 | **Listar e buscar contas** por nome, CPF/CNPJ, e-mail do titular e situação (pendente, em teste, ativa, inadimplente, suspensa, encerrada, recusada), com indicadores de uso: número de usuários, de pacientes, de agendamentos no mês e armazenamento usado. Pacientes, agendamentos e armazenamento são **contados uma vez por dia**, de madrugada, e a tela mostra a data da contagem. Os agendamentos são os marcados para o mês atual, passados e futuros, sem os cancelados. Pendente e recusada são situações do pedido e aparecem em "Cadastros"; encerrada entra com a fase do encerramento (D-094), e a página dessa conta mostra só a situação, as datas, as contagens e o andamento do pacote (D-096). | Nova + Ajustada (D-095) |
| RN-BKO-022 | **Editar dados cadastrais** da conta. | Nova |
| RN-BKO-023 | **Suspender** e **reativar** conta, com motivo obrigatório (RN-IAM-005). Suspender encerra as sessões ativas dos usuários da conta. | Nova |
| RN-BKO-024 | **Encerrar** conta: exige motivo, confirmação digitando o nome da conta e novo código 2FA (RN-BKO-016). Vale para conta em qualquer situação, sem suspender antes. O operador marca "a pedido do titular", com a data do pedido, ou segue o aviso da RN-BKO-036. O acesso de todos os usuários e os links de anamnese param na hora, e começa o tratamento de dados da RN-BKO-031 a RN-BKO-035. O encerramento só fica definitivo depois de **7 dias** (RN-BKO-037). | Nova (D-010, D-017) + Ajustada (D-094, D-096) |
| RN-BKO-031 | **Exportação para a clínica**: ao encerrar, o sistema gera automaticamente um pacote com **todos** os dados da conta, em formatos abertos. É um `.zip` com planilhas CSV na raiz (pacientes, agenda, planos, parcelas, pagamentos, catálogo, usuários com nome e papel, faturas e notas da assinatura) e uma pasta por paciente: PDF legível do prontuário, receitas e atestados em PDF, dados em JSON e os **arquivos de exame originais**. Anulados entram marcados, com motivo; evoluções e anamneses, com todas as versões; rascunhos, só nos dados. Ficam de fora senhas, links, registros de acesso e anotações internas do backoffice. Pacote grande é dividido em partes de até 2 GB, cada uma um `.zip` completo. É gerado em segundo plano, com meta de 24 horas; o backoffice vê só o andamento. Sai mesmo com fatura em aberto. Cada módulo contribui com a sua parte (ADR-0011). | Nova (D-017) + Ajustada (D-096) |
| RN-BKO-032 | O pacote é entregue ao titular por **link de download** enviado ao e-mail dele. O link exige confirmação por código enviado ao mesmo e-mail (6 dígitos, válido por 10 minutos, até 5 tentativas), vale por **90 dias** e cada download fica na auditoria. Se ninguém baixou, o titular recebe lembretes 30 e 7 dias antes do fim. O backoffice pode gerar um novo link dentro desse prazo, a pedido do titular. Pode também enviá-lo a **outro e-mail**, com motivo e novo código 2FA, depois de conferir a identidade fora do sistema; o endereço antigo é avisado. Depois dos 90 dias, o pacote é apagado. | Nova (D-017) + Ajustada (D-096) |
| RN-BKO-033 | **Guarda pelo prazo legal**: 90 dias depois do encerramento, os dados saem do banco para **arquivos criptografados**, um por paciente e um da conta, **inacessíveis** pela aplicação e pelo backoffice, com a chave fora do banco. Antes de apagar do banco, o sistema relê cada arquivo e confere quantidades e conteúdo; com qualquer diferença, nada é apagado e o operador recebe um alerta. Prazos: paciente com registro clínico, 20 anos do último registro (RN-PAC-034); paciente sem registro clínico, 5 anos do encerramento; agenda, planos e pagamentos seguem o paciente; o registro de acessos ao prontuário fica até a eliminação do último paciente. Faturas e notas da assinatura ficam 5 anos, contados de 1º de janeiro do ano seguinte à emissão. | Nova (D-017, D-019) + Ajustada (D-096) — prazos a confirmar com advogado e contador |
| RN-BKO-034 | **Eliminação ao fim do prazo**: uma rotina diária apaga o arquivo de cada paciente quando o prazo dele termina. Ficam só a situação, as datas, as contagens e a trilha de auditoria do encerramento, sem nome nem documento. O backoffice vê só quantos arquivos foram eliminados. | Nova (D-017) + Ajustada (D-096) |
| RN-BKO-035 | Durante a guarda, se houver requisição legal (ordem judicial, pedido do titular dos dados pela LGPD), a extração só é feita por procedimento documentado fora das telas (comando no servidor), com registro na auditoria. O comando extrai um paciente ou a conta inteira, pede o número do processo ou do pedido, quem autorizou e o motivo, e gera um arquivo com senha fora da área pública. | Nova (D-017) + Ajustada (D-096) |
| RN-BKO-036 | **Aviso de encerramento**: sem pedido do titular, o operador envia antes um aviso por e-mail, com motivo, e só pode encerrar **30 dias depois**. Se a conta pagar o que deve nesse prazo, o aviso é cancelado sozinho. | Nova (D-096) |
| RN-BKO-037 | **Desfazer o encerramento**: até 7 dias depois, o backoffice pode desfazer, com motivo e novo código 2FA. A conta volta à situação que as datas indicarem. Depois disso, não há volta. | Nova (D-096) |
| RN-BKO-038 | **Clínica que volta** depois dos 7 dias: conta nova e vazia, criada só pelo backoffice, sem os dados antigos. O CPF ou CNPJ e os e-mails dos usuários da conta encerrada são liberados quando o encerramento fica definitivo. O site continua recusando o documento (RN-ASS-022). | Nova (D-096) |
| RN-BKO-025 | **Reenviar convite** ao titular e **trocar o titular** da conta para outro usuário ativo da mesma conta (motivo obrigatório). | Nova |
| RN-BKO-026 | **Dados de referência da plataforma**: feriados nacionais, estaduais e municipais por ano (PRD-003, RN-AGE-040) e o modelo de dados iniciais copiado para contas novas (procedimentos, modelos de evolução, exames, receitas). | Nova |
| RN-BKO-027 | O backoffice **não mostra** dados de pacientes, prontuário, agendamentos ou valores individuais. Vê só contagens e totais agregados por conta. | Nova (LGPD) |
| RN-BKO-028 | O backoffice **não** permite "entrar como" um usuário da clínica (impersonação) e não mostra dados clínicos nem de pacientes. O suporte trabalha com o que o cliente descreve e com os dados de conta, assinatura e uso. Evolução futura, fora da v1: acesso **só de leitura**, autorizado pelo titular na própria plataforma, com prazo de validade, revogável a qualquer momento, com aviso visível na sessão e registro de cada tela vista na auditoria. | Nova (D-018) |
| RN-BKO-029 | **Faturas**: listar por conta e por situação (abertas, vencidas em carência, inadimplentes, pagas); registrar pagamento; cancelar ou dar desconto com motivo; prorrogar período de teste; editar as instruções de pagamento enviadas às clínicas. Regras no PRD-009 §5 a §7. | Nova (D-007, D-008, D-009) |
| RN-BKO-030 | Painel do backoffice: pedidos pendentes, contas em teste (com fim próximo), faturas vencidas em carência, contas inadimplentes e receita prevista do mês. "Fim próximo" é o teste que termina em **até 7 dias**. A **receita prevista** é o que vence no mês: faturas pagas e em aberto, já com o desconto, mais as que ainda serão emitidas e vencem no mês. Ficam de fora as canceladas e as futuras de contas inadimplentes ou suspensas. | Nova + Ajustada (D-095) |

## 5. Critérios de aceite

- CA-BKO-001: requisição ao backoffice de IP fora da lista responde 404, inclusive na tela de login.
- CA-BKO-002: requisição com `X-Forwarded-For` forjado, vinda de um proxy não confiável, é avaliada pelo IP de conexão e recusada.
- CA-BKO-003: com a lista de IPs vazia, nenhuma requisição é aceita.
- CA-BKO-004: o cookie de sessão da aplicação das clínicas não autentica no backoffice (e vice-versa).
- CA-BKO-005: depois de 5 senhas erradas, a sexta tentativa, mesmo correta, é recusada por 15 minutos.
- CA-BKO-006: suspender uma conta encerra a sessão de um usuário logado nela; a próxima requisição dele responde `ACCOUNT_NOT_ACTIVE` (situação `suspended`).
- CA-BKO-007: não existe rota HTTP para criar operador nem para redefinir o 2FA.
- CA-BKO-009: operador com senha correta e sem código TOTP não acessa nenhuma tela; com código errado, a tentativa conta para o bloqueio.
- CA-BKO-010: o mesmo código TOTP usado duas vezes na mesma janela é recusado na segunda.
- CA-BKO-011: um código de recuperação funciona uma única vez.
- CA-BKO-012: operador recém-criado só vê as telas de troca de senha e de cadastro do autenticador até concluir as duas.
- CA-BKO-013: encerrar conta com o último código há mais de 15 minutos pede novo código antes de executar.
- CA-BKO-014: ao encerrar, o titular recebe o link; o pacote contém os arquivos de exame originais, todas as versões de anamnese e as receitas em PDF.
- CA-BKO-015: o link de exportação não funciona sem o código enviado por e-mail, nem depois de 90 dias.
- CA-BKO-016: depois do encerramento, nenhum endpoint da aplicação nem tela do backoffice devolve dados da conta (só a situação e as contagens).
- CA-BKO-017: com o relógio no fim do prazo de guarda de um paciente, a rotina apaga o arquivo dele e mantém os dos outros; rodar duas vezes dá o mesmo resultado.
- CA-BKO-019: conta encerrada por engano e desfeita no 7º dia volta a funcionar com todos os dados; no 8º dia, a ação não existe mais.
- CA-BKO-020: sem pedido do titular, encerrar 29 dias depois do aviso é recusado; com 30, é aceito. Se a conta pagou nesse prazo, é preciso um aviso novo.
- CA-BKO-021: conta com fatura em aberto é encerrada e o titular recebe o pacote.
- CA-BKO-022: com um arquivo da guarda alterado, a conferência falha e nenhuma linha é apagada do banco.
- CA-BKO-023: depois dos 7 dias, um dentista da conta encerrada pode ser convidado por outra clínica com o mesmo e-mail.
- CA-BKO-018: não existe rota nem ação no backoffice que crie sessão de usuário da clínica ou devolva dados de pacientes ou do prontuário.
- CA-BKO-008: nenhuma tela ou ação do backoffice consulta tabelas dos módulos `Patients`, `ClinicalRecords`, `Scheduling` ou `Receivables` (teste de arquitetura: o backoffice só usa `Contracts` de consultas agregadas).

## 6. Questões em aberto

- ~~Q-BKO-01~~: respondida pela D-005. Há cadastro no site, mas a conta só é ativada com aceite no backoffice; o backoffice também pode criar contas.
- ~~Q-BKO-02~~: respondida pela D-016. 2FA obrigatório para todos os operadores.
- ~~Q-BKO-03~~: respondida pela D-017. Exportação entregue à clínica, guarda inacessível pelo prazo legal e anonimização ao fim (RN-BKO-031 a RN-BKO-035).
- ~~Q-BKO-04~~: respondida pela D-018. Sem impersonação na v1; no futuro, só leitura autorizada pelo titular, com prazo e auditoria (RN-BKO-028).

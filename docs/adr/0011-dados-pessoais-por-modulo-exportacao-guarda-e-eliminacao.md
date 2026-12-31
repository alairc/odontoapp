# ADR-0011 — Dados pessoais por módulo: exportação, guarda e eliminação

- **Status:** Proposto
- **Data:** 2026-12-31
- **Substitui, quando aceito:** só o prazo do item 7 do ADR-0007. Em conta encerrada, o objeto original sai do bucket depois de copiado e conferido na guarda, e não no fim do prazo.
- **RNs relacionadas:** RN-PAC-032 a RN-PAC-034, RN-BKO-024, RN-BKO-031 a RN-BKO-035, RN-GER-009

## Contexto

Os dados de um paciente estão em vários schemas, e um módulo não lê o schema do outro (ADR-0001). Três necessidades passam por todos eles:

- exportar um paciente ou uma conta inteira (RN-PAC-032, RN-BKO-031);
- guardar os dados de conta encerrada, criptografados e inacessíveis, por 20 anos (RN-BKO-033, D-019);
- eliminar os dados no fim do prazo, que conta paciente por paciente (RN-BKO-034, RN-PAC-034).

A aplicação não pode apagar dados clínicos (ADR-0010), e o backoffice não pode lê-los (ADR-0016).

## Decisão

1. **Cada módulo cuida dos seus dados.** O `Shared` define a interface `PersonalDataContributor`. Cada módulo com dados de conta a implementa e a registra: descreve os dados de um paciente e os da conta, informa a data do último registro clínico e apaga os próprios registros.
2. **Um formato só.** A exportação do paciente, o pacote da conta e a guarda usam o mesmo conteúdo: JSON, PDF legível e arquivos originais, com um manifesto de quantidades e SHA-256, e a versão do formato.
3. **Módulo dono do processo.** `AccountClosure`, com o schema `closure`: encerramento, pacote, guarda e prazos. O backoffice só dispara e acompanha, por contrato. A conta encerrada bloqueia o acesso pelo caminho da suspensão (ADR-0013).
4. **Papel de sistema.** Exportação da conta, guarda e eliminação rodam com `odonto_system`, em classes de `config/system-jobs.php` (ADR-0004). Só esse papel recebe `DELETE` no schema `clinical`; o `odonto_app` continua sem ele. A exportação de um paciente em conta ativa roda com `odonto_app`, sob RLS.
5. **Guarda em arquivos criptografados.** Um arquivo por paciente e um da conta, no armazenamento privado, em área separada. Cada conta tem a sua chave, protegida por uma chave mestra que fica fora do banco. O banco guarda só o identificador do arquivo e a data de eliminação, sem nome nem documento.
6. **Copiar, conferir, apagar.** O sistema grava os arquivos, relê, decifra e compara com o banco. Só então apaga, módulo por módulo. Qualquer diferença interrompe o processo e gera alerta. Cada passo pode rodar de novo sem efeito.
7. **Eliminar é apagar o arquivo.** Uma rotina diária apaga os vencidos. Com o último arquivo, apaga também a chave da conta. Em conta ativa, a eliminação de um paciente com pedido e prazo vencido usa a mesma interface.
8. **Prazos como parâmetro.** Ficam na configuração do sistema, nunca por clínica (RN-PAC-034).

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Manter os dados nas tabelas, com o acesso bloqueado | Toda migration dos próximos 20 anos teria de tratar dados de contas encerradas; a criptografia seria só a do disco |
| Um processo central que lê todos os schemas | Quebra as fronteiras do ADR-0001 e esquece tabela nova |
| Cópia do banco (`pg_dump`) por conta | Depende da versão do sistema para ser lida e não separa os pacientes, que vencem em datas diferentes |
| Um arquivo criptografado por conta | Obrigaria a regravar o arquivo inteiro a cada paciente que vence |
| Só descartar a chave no fim | Os prazos são por paciente e a chave é da conta |

## Consequências

- Positivas: dados de quem saiu ficam fora do banco e do alcance da aplicação; a eliminação é simples e verificável; módulo novo entra pela mesma interface.
- Negativas: a perda da chave mestra perde os dados guardados, o que exige cópia separada e teste de recuperação (ADR-0014). Uma falha na conferência pode apagar algo que não foi guardado, por isso a espera de 90 dias.
- As cópias de segurança do banco ainda contêm os dados até serem descartadas (ADR-0014).
- Obrigatório: toda tabela com `clinic_id` pertence a um contribuidor ou está numa lista de exceções com o motivo.

## Conformidade

- Teste de integração que lê o catálogo do PostgreSQL e falha se uma tabela com `clinic_id` não estiver em nenhum contribuidor nem na lista de exceções.
- Teste de integração: exportar, guardar, reler e comparar uma conta fictícia completa; com um arquivo alterado, nada é apagado.
- Teste de integração: depois da retirada, nenhuma tabela dos contribuidores tem linha da conta, e as outras contas continuam iguais.
- Teste com `FrozenClock`: eliminação só no fim do prazo de cada paciente; rodar duas vezes dá o mesmo resultado (CA-BKO-017).
- Teste de permissão: `odonto_app` e `odonto_backoffice` não leem a guarda nem apagam no schema `clinical`.

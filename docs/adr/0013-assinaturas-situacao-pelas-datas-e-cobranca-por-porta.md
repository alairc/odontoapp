# ADR-0013 — Assinaturas: situação pelas datas, leitura por contrato e cobrança por porta

- **Status:** Aceito
- **Data:** 2026-12-30
- **Substitui:** só a parte do ADR-0002 (Decisão, item 4) que previa uma projeção da situação da conta no `IdentityAccess`. O bloqueio na borda, com 402, continua valendo.
- **RNs relacionadas:** RN-ASS-001 a RN-ASS-072, RN-IAM-003, RN-IAM-005, RN-BKO-019 a RN-BKO-030

## Contexto

O PRD-009 define planos com versões, cadastro pelo site com aprovação, 60 dias de teste, faturas e bloqueio por inadimplência. As respostas do dono do produto (D-094) fecharam os pontos em aberto. Quatro escolhas são de arquitetura:

- **Onde fica o cadastro antes da aprovação.** Registrar a clínica publica `ClinicRegistered`, e outros módulos copiam os dados iniciais na hora. Um pedido recusado deixaria dados em vários schemas.
- **Quem decide a situação da conta.** Uma rotina que muda a situação pode falhar ou atrasar. Aí a conta fica bloqueada depois de paga ou liberada depois de vencida.
- **Como os outros módulos sabem a situação.** O ADR-0002 previa uma cópia atualizada por eventos. O pagamento precisa liberar o acesso na requisição seguinte (RN-ASS-065), e a fila não garante isso.
- **Como a cobrança evolui.** A v1 é manual; um gateway entra depois (D-007).

## Decisão

1. **Módulo próprio.** `Subscriptions`, com o schema `subscriptions`: planos e versões, assinaturas, faturas, pedidos de cadastro e pedidos de troca.
2. **O cadastro do site é um pedido.** Ele fica só no `Subscriptions`. A aprovação registra a clínica pelo contrato do `Clinics` e convida o titular pelo contrato do `IdentityAccess`, no mesmo caminho da conta criada pelo backoffice. Nenhuma senha é guardada no pedido.
3. **A situação é calculada pelas datas.** Teste, ativa e inadimplente saem do fim do teste, dos vencimentos e dos pagamentos, no fuso da clínica, com o `Clock`. Só a suspensão é gravada. A rotina diária gera faturas e publica eventos; ela não decide o acesso.
4. **Leitura por contrato.** O `IdentityAccess` pergunta a situação ao `Subscriptions` no login e a cada requisição autenticada, por uma interface nos `Contracts`. Os limites do plano seguem o mesmo caminho: quem convida usuário ou recebe arquivo pergunta o limite e conta o próprio uso.
5. **Bloqueio na borda.** Um middleware responde 402 `ACCOUNT_DELINQUENT` fora de uma lista fechada de rotas (RN-ASS-062) e encerra a sessão de conta suspensa. Rota nova nasce bloqueada.
6. **Cobrança atrás de portas.** `BillingGateway`, com o adaptador manual na v1. A nota fiscal automática entrará por `InvoiceIssuer` (D-014).
7. **Fatura única por ciclo.** Uma chave única no banco, por assinatura e início do período, impede a duplicada (RN-ASS-056).
8. **Isolamento.** Tabela com conta tem `clinic_id` e RLS (ADR-0004). Planos e pedidos de cadastro não têm conta: a aplicação das clínicas não lê os pedidos, e o site só lê os planos ativos e visíveis.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Criar clínica e usuário pendentes no cadastro | Dados iniciais copiados antes da hora, senha guardada de quem não é cliente e exclusão em vários módulos quando o pedido é recusado |
| Rotina diária que grava a situação | Se ela falha, a conta fica bloqueada ou liberada errado |
| Projeção da situação no `IdentityAccess` (ADR-0002) | A liberação depois do pagamento dependeria da fila |
| Gateway de pagamento já na v1 | Contraria a D-007 |

## Consequências

- Positivas: pagamento e estorno valem na requisição seguinte; recusar um pedido não deixa rastro em outros módulos; o gateway entra sem mudar as regras.
- Negativas: cada requisição autenticada faz uma consulta a mais, por chave. Se pesar, um cache curto entra atrás do contrato.
- O encerramento de conta, com exportação, guarda e anonimização, fica fora deste ADR e depende do ADR-0011.

## Conformidade

- Teste de unidade com `FrozenClock` para teste, carência e bloqueio, com virada de mês e fuso.
- Teste de feature gerado da tabela de rotas: com conta inadimplente, toda rota fora da lista responde 402.
- Teste de integração: gerar as faturas duas vezes no mesmo dia cria uma só por ciclo.
- Teste de arquitetura do ADR-0001: os outros módulos só usam os `Contracts` do `Subscriptions`.

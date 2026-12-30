# RP-1 — Parcela em aberto impede excluir o paciente

Janela C, branch `fix/rn-pac-031-parcelas`, saída da `feat/fase-5-prontuario` em `82acc70`. Fecha a RN-PAC-031 (D-087), achado da R-3.

## O que entrou

- **`DELETE /patients/{id}`** responde 422 `PATIENT_HAS_OPEN_INSTALLMENTS` quando há parcela não quitada, com um motivo por plano ("O plano 2026-001 tem 3 parcelas em aberto."). Parcela paga em parte ou com pagamento estornado conta como em aberto. Plano quitado ou cancelado não impede.
- Com agendamentos futuros também, a resposta traz os dois motivos de uma vez.
- **Contrato `PlanAccounts::withOpenInstallments`** no `Receivables`, lido pelo `Patients`.
- **Janela de exclusão** no app: lista cada agendamento e cada plano que impede.

Sem migration.

## Decisão técnica

| ID | Decisão |
|---|---|
| T-356 | **O motivo traz o número do plano e quantas parcelas, sem valores**: quem exclui pacientes pode não ter `plans.view`. Se há agendamentos e parcelas, o `code` principal é o dos agendamentos, e `reasons[]` traz tudo. |

## Como verificar

- `make test f="tests/Feature/Patients tests/Feature/Receivables tests/Feature/TreatmentPlans tests/Feature/Reporting"`
- `make front-test`

Resultado: 444 testes de back-end (com arquitetura) e 543 de front. Na mutação, o código novo não deixou sobreviventes.

Cinco testes antigos excluíam pela API um paciente com parcelas em aberto. Eles agora usam `RemovedDebtor`, que simula quem foi excluído antes desta correção.

## O que ficou de fora e por quê

- **Pacientes com dívida já excluídos antes:** continuam excluídos. A correção só vale daqui para a frente.
- **Plano recém-aprovado:** a conta do plano é aberta por evento, logo depois da aprovação. Nesse intervalo curto, a exclusão ainda não enxerga as parcelas.
- **`make ci` completo:** fica para a R-7.

## Próximo passo

R-6 (telas dos relatórios), que pede o ok dos protótipos.

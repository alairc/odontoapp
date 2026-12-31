# ADR-0009 — Migração de dados do legado

- **Status:** Aceito (D-097)
- **Data:** 2026-12-31
- **RNs relacionadas:** RN-MIG-001 a RN-MIG-056, RN-AGE-004, RN-AGE-037, RN-CAT-008, RN-CAT-012, RN-GER-004, RN-GER-009

## Contexto

O sistema novo foi escrito do zero (ADR-0001), e os dados das clínicas vêm depois, do MySQL do legado. As diferenças são grandes: dinheiro em `float`, horários sem fuso, IDs sequenciais, autores que podem faltar, documentos em texto livre, arquivos numa pasta pública e regras que o servidor antigo não verificava. O banco novo recusa parte disso, com `CHECK`, `EXCLUDE` e RLS.

São dados de saúde. Quem desenvolve a rotina não pode vê-los.

## Decisão

1. **Módulo `Migration`**, em `backend/src/Migration`, com schema próprio. É temporário: sai do projeto depois da última clínica, por uma migration que remove o schema.
2. **Leitura:** conexão MySQL própria, só de leitura, configurada apenas onde a migração roda. Só o módulo `Migration` a usa.
3. **Escrita pelo módulo dono:** cada módulo publica em `Contracts\Import` um importador. Ele recebe dados já convertidos, grava as próprias tabelas e valida com os VOs do domínio. O `Migration` nunca escreve no schema de outro módulo.
4. **RLS ligado:** a escrita usa o papel `odonto_app`, com o `TenantContext` da clínica em migração. O ADR-0004 previa `odonto_system` para o ETL. Não é preciso, porque a rotina trata uma clínica por vez, e o RLS vira uma proteção contra misturar contas.
5. **Mapa de IDs:** a tabela `migration.legacy_map` liga clínica, tabela e ID antigos ao UUID novo. As tabelas dos módulos não ganham coluna `legacy_id`. O mapa permite retomar uma execução interrompida sem duplicar.
6. **Conta vazia:** o comando `migration:import {clinic}` só aceita uma conta sem dados de negócio, ou uma execução anterior dele mesmo. Refazer do zero é recriar o banco do ensaio.
7. **Sem efeitos colaterais:** o importador não publica eventos de domínio. Nenhum e-mail sai e nenhum consumidor reage. O que os consumidores criariam é gravado pelo importador do módulo dono. Cada clínica gera um registro de auditoria por tabela, com a contagem.
8. **Conversões num lugar só:** classes puras e testadas para dinheiro (arredonda ao centavo), horário (fuso da clínica para UTC), horário final (id até 702 soma 30 minutos) e situação.
9. **Datas originais:** criação e registro clínico mantêm a data do legado, porque o prazo de guarda conta delas (D-019). O momento da importação fica só na auditoria.
10. **Exceções explícitas:** registro que quebra uma regra nova e precisa entrar leva a marca de migrado, e a restrição do banco só abre exceção para essa marca.
11. **Arquivos:** copiados para o `FileStorage` (ADR-0007), com tamanho e hash conferidos.
12. **Relatório por clínica:** contagens, somas em centavos e lista de exceções com ID antigo e motivo, sem dado pessoal. Diferença sem motivo listado termina o comando com erro.
13. **Dados reais** só no ambiente protegido do ensaio e da produção. Os testes usam um MySQL com o esquema do legado e dados fictícios.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Rotina única com SQL direto em todos os schemas | Quebra as fronteiras de módulo (ADR-0001) e repete regras que já existem no domínio |
| Usar os casos de uso normais | Recusariam registros antigos, usariam a data de hoje, publicariam eventos e enviariam e-mails |
| Sincronizar os dois sistemas durante um período | Exige mudar o legado e resolver conflitos nos dois sentidos |
| `pgloader` ou ferramenta parecida | Copia tabelas; aqui quase nenhuma tabela é igual |
| Coluna `legacy_id` em cada tabela | Deixa para sempre no esquema algo que só serve na migração |

## Consequências

- **Positivas:** fronteiras e RLS continuam valendo; dá para repetir o ensaio; a clínica confere antes de trocar.
- **Custos:** um importador por módulo e um MySQL a mais no ambiente de testes.
- **Passa a ser obrigatório:** coluna nova obrigatória, criada antes da troca, precisa dizer o que o importador grava nela.

## Conformidade

- `arch()`: só `Migration` usa a conexão do legado; nenhum módulo depende de `Migration`; `Contracts\Import` só é usado por ele.
- Teste de integração por módulo, com o banco fictício, incluindo `D-05: migração converte horário final dos registros com id ≤ 702`.
- Teste de duas clínicas: a importação de uma não grava nada na outra.
- Teste das datas: o último registro clínico depois da importação é o mesmo do legado.
- Teste de repetição: rodar duas vezes não duplica.
- Teste do relatório: nenhum dado pessoal na saída.

# ADR-0007 — Armazenamento de arquivos clínicos por porta, em S3 privado

- **Status:** Aceito
- **Data:** 2026-12-23
- **RNs relacionadas:** RN-PRO-030, RN-PRO-031, RN-PRO-032, RN-PRO-033, RN-PRO-034, RN-PRO-044, RN-PAC-032, RN-GER-009

## Contexto

O legado grava os resultados de exame em `public/files/`, servidos sem login (problema S-05). Qualquer pessoa com o endereço baixa o arquivo de um paciente. Também guarda só a imagem comprimida a 30%, o que pode prejudicar o diagnóstico.

O prontuário (PRD-004) precisa de arquivos de exame (JPEG, PNG, HEIC, PDF e DICOM, até 50 MB cada), do logotipo da clínica nos documentos e, depois, dos exames originais na exportação LGPD (D-042). Tudo é dado pessoal sensível. A guarda é de 20 anos (D-019).

## Decisão

1. **Porta no Shared.** Os módulos gravam e leem arquivos só pela porta `FileStorage` (em `Shared\Application`), nunca pela fachada `Storage` do Laravel. A porta oferece gravar um conteúdo sob uma chave, ler, apagar e gerar um link assinado de leitura com validade.
2. **Adaptador S3.** A implementação usa a API S3:
   - em desenvolvimento, testes e CI: **MinIO** num container do Compose, com tag exata;
   - em produção: um provedor compatível com S3 com dados no Brasil, escolhido no deploy (ADR-0014).
3. **Bucket privado.** Nada é público: sem política de leitura anônima e sem `visibility => public`. A criptografia em repouso fica ligada no bucket.
4. **Download por link assinado de 5 minutos.** O link é gerado pela aplicação, por um caso de uso que checa `clinical.view` e a clínica dona do arquivo (RN-PRO-030). Link vencido ou alterado responde 403 (CA-PRO-003).
5. **Chave com a clínica.** A chave do objeto começa pelo `clinic_id` (`<clinic_id>/<módulo>/<uuid>`). O nome original fica no banco, nunca na chave.
6. **Original sem perda.** O arquivo é guardado como chegou (RN-PRO-032). O tipo é verificado pelo conteúdo antes de gravar (RN-PRO-031).
7. **Remoção lógica.** Remover marca o registro no banco e audita. O objeto só é apagado depois do prazo de guarda, por job do sistema (RN-PRO-033).

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Disco local privado (`storage/app`) | Não escala para mais de um servidor, complica backup e o link assinado depende do servidor da aplicação servir o arquivo |
| Banco (`bytea`) | Arquivos de até 50 MB incham o banco, o backup e a replicação |
| Fachada `Storage` direto nos módulos | Espalha a decisão pelo código e impede testar sem o S3; a porta permite um adaptador em memória nos testes de unidade |

## Consequências

- Positivas: fim do S-05; o mesmo código roda em desenvolvimento e em produção; backup e retenção ficam no provedor.
- Negativas: mais um container no Compose (MinIO); custo do provedor em produção.
- Obrigatório: nenhum módulo grava em `public/` nem usa `Storage::` fora do adaptador; todo arquivo tem registro no banco com `clinic_id` e RLS.

## Conformidade

- Teste `arch()`: `Illuminate\Support\Facades\Storage` só no adaptador do Shared.
- Teste de integração contra o MinIO do Compose: link assinado funciona dentro de 5 minutos e responde 403 depois (com `FrozenClock`) e com assinatura alterada.
- Teste de isolamento: arquivo de outra clínica responde 404.
- A regra 11 do `CLAUDE.md` (nada em `public/`) continua valendo.

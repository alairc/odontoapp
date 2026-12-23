# ADR-0008 — Geração de documentos PDF por porta, com Gotenberg

- **Status:** Aceito
- **Data:** 2026-12-23
- **RNs relacionadas:** RN-PRO-022, RN-PRO-042, RN-PRO-043, RN-PRO-044, RN-PRO-045, RN-PLA (orçamento, D-049), RN-REL (relatórios, D-051), RN-PAC-032

## Contexto

O legado gera a receita e o atestado em PDF A5 no servidor, com layout fixo. O sistema novo precisa de PDFs para receita, atestado e solicitação de exame (PRD-004), orçamento com linha de assinatura (D-049), relatórios (D-051, com "Imprimir" no mesmo layout do PDF, em retrato ou paisagem) e a exportação LGPD (D-042).

Os protótipos (ReceitaImpressao, AtestadoImpressao, RelatorioImpressao) são páginas HTML. Bibliotecas PHP de PDF (dompdf, mPDF) entendem só parte do CSS, e o PDF sairia diferente da impressão.

## Decisão

1. **Porta no Shared.** Os módulos geram PDF só pela porta `DocumentRenderer` (em `Shared\Application`): recebe HTML completo (com CSS embutido), o formato (A5 ou A4) e a orientação, e devolve os bytes do PDF.
2. **Adaptador Gotenberg.** A implementação chama o **Gotenberg** (Chromium em container, por HTTP) num container do Compose, com tag exata. Ele não tem acesso à internet nem ao banco: recebe só o HTML.
3. **HTML no back-end.** O HTML de cada documento é montado por template Blade no módulo dono, com os dados já resolvidos (nome da clínica, logotipo em `data:` URI, CRO). Nenhum recurso externo é carregado.
4. **Sem guardar o PDF.** O PDF é gerado na hora, a partir do documento emitido, que é imutável (RN-PRO-046). Assim não há arquivo para guardar nem para ficar desatualizado.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| dompdf ou mPDF (PHP puro) | CSS limitado (sem grid e flex completo); o PDF diverge do HTML de impressão |
| PDF gerado no navegador (`window.print`) | Não serve para a exportação LGPD nem para envio por e-mail; depende do navegador de cada clínica |
| Chromium dentro da imagem PHP | Imagem muito maior, processo pesado no mesmo container do PHP-FPM |

## Consequências

- Positivas: o PDF sai igual à página de impressão; um só mecanismo para todos os módulos.
- Negativas: mais um container no Compose; latência de uma chamada HTTP por documento.
- Obrigatório: template sem recurso externo; o container do Gotenberg não fica exposto fora da rede do Compose.

## Conformidade

- Teste `arch()`: nenhuma biblioteca de PDF no `composer.json` além do cliente HTTP do adaptador; a porta só é implementada no Shared.
- Teste de integração contra o Gotenberg do Compose: um documento A5 gera um PDF válido (cabeçalho `%PDF-`, tamanho da página).
- Testes de unidade dos casos de uso usam um adaptador falso que guarda o HTML recebido, para conferir o conteúdo (CRO, seções de uso interno e externo, CA-PRO-004).

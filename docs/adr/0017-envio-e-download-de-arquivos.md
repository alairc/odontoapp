# ADR-0017 — Envio e download de arquivos pela aplicação, com Garage no ambiente local

- **Status:** Aceito
- **Data:** 2026-12-24
- **Substitui:** o item 2 do ADR-0007 só no ambiente local (MinIO → Garage). O resto do ADR-0007 continua valendo.
- **RNs relacionadas:** RN-PRO-030, RN-PRO-031, RN-PRO-032, RN-PRO-034, RN-PRO-044, RN-ASS-009

## Contexto

O ADR-0007 decidiu a porta `FileStorage`, o S3 privado, o link de 5 minutos e a remoção lógica. Ficaram em aberto o caminho do arquivo no envio e no download, e a ferramenta do ambiente local.

Três fatos pesam:

- O MinIO parou de publicar imagens oficiais em outubro de 2025. O repositório foi arquivado em 2026 e as imagens `minio/minio` saíram do Docker Hub. Usar uma imagem de terceiros fere a política de versões (fonte oficial, versão estável).
- A CSP do app é fixa (`default-src 'self'`, ADR-0006). Um link assinado do próprio S3 aponta para outro endereço e exigiria abrir a CSP.
- O tipo do arquivo é conferido pelo conteúdo antes de gravar (RN-PRO-031), e a cota da clínica é conferida antes de aceitar o arquivo (RN-PRO-034).

## Decisão

1. **Garage no ambiente local (D-083).** Desenvolvimento, testes e CI usam o Garage (`dxflrs/garage`, tag exata) no Compose, sem porta publicada. Um nó, uma cópia. `make up` cria o layout, a chave da aplicação e os buckets `odonto-files` e `odonto-files-test` (`scripts/garage-init.sh`, que pode rodar de novo sem efeito). Na CI, os dados ficam em tmpfs. Produção continua com um provedor S3 com dados no Brasil, com criptografia em repouso (ADR-0007). O Garage não cifra em repouso, e isso só vale para o ambiente local.
2. **Envio pela API, um arquivo por requisição.** O arquivo chega em `multipart/form-data` à aplicação. Ela confere tamanho e tipo pelo conteúdo, reserva a cota da clínica com trava de linha, grava o objeto e registra tudo numa transação. Se a transação falhar, o objeto gravado é apagado. Cada arquivo tem a sua resposta, e um erro não derruba os outros. Os limites de corpo são de 55 MB no nginx (dois, o do backend e o proxy do front) e no PHP (`upload_max_filesize` 51M, `post_max_size` 55M).
3. **Download pela aplicação, com link assinado por ela.** O link é uma rota da API com `expires` (segundos Unix) e `signature` (HMAC-SHA256 de `<recurso>|<expires>`), válido por 5 minutos (`SignedLinks`, no `Shared`). A chave é derivada do `APP_KEY` e serve só para isso. A rota exige também a sessão de um usuário da clínica dona: outra clínica recebe 404. Assinatura alterada ou vencida recebe 403 (CA-PRO-003). A resposta vem do S3 em fluxo, com `Cache-Control: no-store` e `X-Content-Type-Options: nosniff`.
4. **Miniatura (D-078).** A miniatura de JPEG e PNG é o próprio original, aberto pelo link assinado e mostrado pequeno. Não se grava arquivo extra e a CSP não precisa de `blob:`.
5. **Chaves.** `<clinic_id>/clinical-records/exam-files/<uuid>` para os exames e `<clinic_id>/clinics/logo/<uuid>` para o logotipo (`StorageKey`, no `Shared`).
6. **Erros da porta.** Falha do S3: `FILE_STORAGE_UNAVAILABLE` (503). Chave sem objeto: `FILE_NOT_STORED` (404).

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Imagem não oficial do MinIO | Fora da política de versões; sem correções de segurança do upstream |
| SeaweedFS | Lança versão toda semana; a mais nova com 2 semanas era a 4.57, no limite da política |
| Envio direto ao S3 por link assinado (PUT) | Abre a CSP e pede CORS no bucket; o tipo e a cota só seriam conferidos depois do arquivo gravado |
| Download por link assinado do próprio S3 | Abre a CSP para o endereço do provedor, expõe o S3 do ambiente local e o vencimento não se testa com `FrozenClock` |
| Gerar miniatura no navegador (`blob:`) | Abre a CSP (`img-src blob:`) sem ganho na v1 |

## Consequências

- Positivas: a CSP não muda; o mesmo fluxo roda no local e em produção; o vencimento do link é testado com `FrozenClock`; nenhuma porta do S3 fica exposta.
- Negativas: os bytes do download passam pelo PHP. Se pesar, a rota pode responder com `X-Accel-Redirect` para o nginx buscar no S3, sem mudar a API. Mais um container no Compose (Garage).
- Obrigatório: nenhum módulo usa `Storage`, Flysystem ou o SDK da AWS fora de `Shared\Infrastructure\Storage`; toda rota de download valida o link com `SignedLinks` e a clínica do usuário.

## Conformidade

- Teste de arquitetura (`SecurityRulesTest`, detector `storage` com autoteste): `Storage`, `Illuminate\Filesystem`, `Illuminate\Contracts\Filesystem`, `League\Flysystem` e `Aws\` só em `src/Shared/Infrastructure/Storage/`.
- Teste de integração contra o Garage do Compose (`FileStorageTest`): grava e lê byte a byte, arquivo acima do limite do multipart, apagar, S3 fora do ar.
- Teste de unidade (`SignedLinksTest`): link válido até 5 minutos e recusado depois, com `FrozenClock`; recurso, prazo ou assinatura alterados são recusados.
- Teste de feature por rota de download (entrega 3, passo 4): 403 com assinatura alterada ou vencida, 404 para outra clínica.

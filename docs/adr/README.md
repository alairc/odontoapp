# ADRs — Decisões de arquitetura

Formato MADR: **Contexto, Decisão, Alternativas consideradas, Consequências, Conformidade** (como a decisão é verificada: teste de arquitetura, lint, CI). ADR aceito não é editado; um novo ADR o substitui.

Nome do arquivo: `NNNN-titulo-em-kebab-case.md`. Modelo em [`0000-modelo.md`](0000-modelo.md).

## ADRs

As decisões abaixo seguem a referência de stack e arquitetura (`referencia-refatoracao.md`). As que já têm arquivo próprio estão **aceitas**; as demais ficam **propostas** até o módulo que depende delas.

| Nº | Título | Decisão proposta | Status |
|---|---|---|---|
| [0001](0001-monolito-modular-ddd-postgresql.md) | Monólito modular com DDD e PostgreSQL | Um app Laravel, módulos = bounded contexts do [mapa de contextos](../diagnostico/mapa-de-contextos.md), um schema PostgreSQL por módulo, sem FK nem `JOIN` entre schemas | Aceito |
| [0002](0002-api-rest-frontend-desacoplado-backoffice-separado.md) | API REST `/api/v1` + front React desacoplado + backoffice separado | Três endereços (`app`, `www`, `backoffice`); API com `problem+json` (inclui 402 `ACCOUNT_DELINQUENT`); front consome só a API; nenhum "admin" dentro da aplicação; Filament apenas no backoffice (ADR-0016) | Aceito |
| [0003](0003-estrategia-de-testes-pest.md) | Estratégia de testes com Pest | Suítes Unit, Integration, Feature, Contract, Architecture e Concurrency; PostgreSQL real; testes citam a RN | Aceito |
| [0004](0004-multi-tenancy-clinic-id-rls.md) | Multi-tenancy por coluna `clinic_id` + Row Level Security | Banco único; toda tabela de negócio tem `clinic_id`; repositórios exigem `TenantContext`; RLS do PostgreSQL como segunda barreira; teste de isolamento gerado por rota | Aceito |
| [0005](0005-docker-em-todos-os-ambientes-makefile.md) | Docker em todos os ambientes + Makefile | Dockerfile multi-stage (dev/ci/prod), Compose com nginx, app, horizon, scheduler, postgres, redis, mailpit; `make ci` | Aceito |
| [0006](0006-frontend-react-vite-spa.md) | Front-end React com Vite (SPA) e site público estático | Dois builds Vite + React + TS (`app` e `site`), mesma origem via Caddy sem servidor Node, sessão Sanctum por cookie, cliente tipado gerado do OpenAPI, CSP estrita fixa (D-025) | Aceito |
| [0007](0007-armazenamento-de-arquivos-clinicos.md) | Armazenamento de arquivos clínicos por porta, em S3 privado | Porta `FileStorage` no Shared; adaptador S3 (MinIO no Compose, provedor S3 no Brasil em produção); bucket privado e criptografado; download por link assinado de 5 min; remoção lógica (D-070). Ambiente local e fluxo de envio e download no ADR-0017 | Aceito |
| [0008](0008-geracao-de-documentos-pdf.md) | Geração de documentos PDF por porta, com Gotenberg | Porta `DocumentRenderer` no Shared; HTML de template Blade convertido pelo Gotenberg (Chromium em container), A5 ou A4; PDF gerado na hora, sem guardar (D-071) | Aceito |
| [0009](0009-migracao-de-dados-do-legado.md) | Migração de dados do legado | Módulo temporário `Migration` lê o MySQL e grava pelo importador de cada módulo, com RLS ligado e sem eventos; mapa de IDs antigos à parte; conversão de `float` para centavos, normalização do horário final (id ≤ 702), cópia dos arquivos para o storage privado e relatório de conferência por clínica | Aceito |
| [0010](0010-prontuario-imutavel-com-versoes-e-auditoria.md) | Prontuário imutável com versões e auditoria | Nada clínico é apagado nem sobrescrito (sem `GRANT DELETE`); correção vira versão; anular com motivo; auditoria de leitura e escrita sem conteúdo clínico | Aceito |
| [0011](0011-dados-pessoais-por-modulo-exportacao-guarda-e-eliminacao.md) | Dados pessoais por módulo: exportação, guarda e eliminação | `PersonalDataContributor` por módulo; um formato só para o paciente, o pacote da conta e a guarda; conta encerrada sai do banco para arquivos criptografados, um por paciente, apagados no fim do prazo (D-096). Substitui o ADR-0007 só no prazo do item 7 | Aceito |
| [0012](0012-notificacoes-por-email.md) | Notificações por e-mail com registro de envio | Módulo `Notifications`: aviso gravado na transação de quem avisa, chave única por conta, até 5 tentativas, texto apagado no fim; e-mail com link secreto continua saindo na hora, sem gravar (D-093) | Aceito |
| [0013](0013-assinaturas-situacao-pelas-datas-e-cobranca-por-porta.md) | Assinaturas: situação pelas datas, leitura por contrato e cobrança por porta | Módulo `Subscriptions`; o cadastro do site é um pedido, e a conta nasce na aprovação; a situação sai das datas, lida por contrato a cada requisição; 402 na borda; `BillingGateway` com adaptador manual na v1 (D-094). Substitui o ADR-0002 só na projeção da situação | Aceito |
| 0014 | Deploy, observabilidade e infraestrutura como código | VPS + Caddy, GHCR, staging → produção, Sentry, Terraform (como na referência) | Proposto |
| [0015](0015-autorizacao-por-permissoes-authorizer.md) | Autorização por permissões com ponto único de checagem | Permissão = chave `<área>.<ação>` declarada por cada módulo em `Contracts`; casos de uso chamam `Authorizer::check(usuário, permissão, recurso?)`; v1 = catálogo completo concedido a todos por padrão, restrição por usuário feita pelo titular ou por Profissionais, titular com todas; perfis e escopo entram depois sem mudar os casos de uso (PRD-001 §2.3 e §2.4) | Aceito |
| [0016](0016-backoffice-isolado-ip-2fa.md) | Backoffice isolado, restrito por senha e IP | Subdomínio próprio, guard e tabela de operadores próprios, lista de IPs autorizados checada no Caddy **e** em middleware (falha fechada), `TRUSTED_PROXIES` explícito, 2FA TOTP obrigatório (com códigos de recuperação e redefinição só por comando), operadores criados só por comando, auditoria imutável, sem acesso a dados clínicos e sem impersonação (teste de arquitetura, D-018) — PRD-008 | Aceito |
| [0017](0017-envio-e-download-de-arquivos.md) | Envio e download de arquivos pela aplicação, com Garage no ambiente local | Envio pela API, um arquivo por requisição, com tipo e cota conferidos antes de gravar; download por link assinado pela aplicação (HMAC, 5 min) e sessão da clínica; Garage no lugar do MinIO no ambiente local (D-083); a CSP não muda | Aceito |
| [0018](0018-relatorios-lidos-por-contrato.md) | Painel e relatórios lidos por contrato, sem projeção | O `Reporting` pergunta ao módulo dono por contratos só de leitura; o dono filtra e soma no próprio schema; sem projeção e sem `JOIN` entre schemas (D-090). Substitui o ADR-0001 só na parte dos relatórios | Aceito |
| [0019](0019-mutacao-so-do-que-mudou.md) | Mutação só do que mudou no `make ci` | `make ci` com mutação só das classes alteradas desde o último verde; `make ci-tests`, sem mutação, no GitHub; `make ci-full`, com o sistema inteiro, só a pedido | Aceito |

## Questões técnicas já identificadas

- ~~**Next.js ou SPA Vite (ADR-0006)?**~~ Decidido: Vite (D-025, ADR-0006).
- **Fuso horário por clínica**: com clínicas em fusos diferentes, "hoje" (atrasos, painel, agenda) depende do fuso da clínica, nunca do servidor. Isso entra no `Clock` do Shared kernel.

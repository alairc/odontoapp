# ADRs — Decisões de arquitetura

Formato MADR: **Contexto, Decisão, Alternativas consideradas, Consequências, Conformidade** (como a decisão é verificada: teste de arquitetura, lint, CI). ADR aceito não é editado; um novo ADR o substitui.

Nome do arquivo: `NNNN-titulo-em-kebab-case.md`. Modelo em [`0000-modelo.md`](0000-modelo.md).

## ADRs planejados

As decisões abaixo seguem a referência de stack e arquitetura (`referencia-refatoracao.md`). Ficam **propostas** até a fase técnica, quando cada uma ganha o próprio arquivo e passa a **Aceito**.

| Nº | Título | Decisão proposta | Status |
|---|---|---|---|
| 0001 | Monólito modular com DDD e PostgreSQL | Um app Laravel, módulos = bounded contexts do [mapa de contextos](../diagnostico/mapa-de-contextos.md), um schema PostgreSQL por módulo, sem FK nem `JOIN` entre schemas | Proposto |
| 0002 | API REST `/api/v1` + front React desacoplado + backoffice separado | API com `problem+json`; front consome só a API; nenhum "admin" dentro da aplicação; Filament apenas no backoffice (ADR-0016) | Proposto |
| 0003 | Estratégia de testes com Pest | Suítes Unit, Integration, Feature, Contract, Architecture e Concurrency; PostgreSQL real; testes citam a RN | Proposto |
| 0004 | Multi-tenancy por coluna `clinic_id` + Row Level Security | Banco único; toda tabela de negócio tem `clinic_id`; repositórios exigem `TenantContext`; RLS do PostgreSQL como segunda barreira; teste de isolamento gerado por rota | Proposto (específico deste projeto) |
| 0005 | Docker em todos os ambientes + Makefile | Dockerfile multi-stage (dev/ci/prod), Compose com nginx, app, horizon, scheduler, postgres, redis, mailpit; `make ci` | Proposto |
| 0006 | Front-end React: Next.js (App Router) com proxy de mesma origem | Igual à referência: cliente tipado gerado do OpenAPI, sessão Sanctum por cookie via proxy. Alternativa a avaliar: SPA Vite + React, já que quase todas as telas são autenticadas | Proposto — **a decidir** |
| 0007 | Armazenamento de arquivos clínicos por porta | Porta `ClinicalFileStorage` com adapter S3-compatível (bucket privado, criptografia, URL assinada de 5 min) e adapter local para dev | Proposto |
| 0008 | Geração de documentos PDF | Receitas, atestados, orçamentos e relatórios gerados no backend por porta `DocumentRenderer` (ex.: Gotenberg/Chromium em container) | Proposto |
| 0009 | Migração de dados do legado | ETL MySQL → PostgreSQL por módulo, com mapa `legacy_id`, conversão de `float` para centavos, normalização do horário final (id ≤ 702), cópia dos arquivos de `public/` para o storage privado e relatório de conferência por clínica | Proposto |
| 0010 | Prontuário imutável com versões e auditoria | Evolução, anamnese e documentos emitidos são versionados ou anulados, nunca sobrescritos/apagados; auditoria de leitura de dados clínicos | Proposto |
| 0011 | LGPD por módulo | `PersonalDataContributor` por módulo para exportação e bloqueio/anonimização, respeitando o prazo de guarda do prontuário | Proposto |
| 0012 | Notificações por eventos | Módulo `Notifications` com tabela de entregas e `dedupe_key`; e-mail no início, WhatsApp/SMS por porta depois | Proposto |
| 0013 | Assinaturas: cadastro com aprovação e cobrança por porta | Módulo `Subscriptions` (PRD-009): planos versionados geridos só no backoffice, cadastro no site em estado pendente, ativação por aprovação; teste de 60 dias; faturas geradas pelo agendador (idempotente); cobrança atrás da porta `BillingGateway` com adaptador **manual** na v1 (backoffice registra o pagamento) e gateway com webhook depois; inadimplência após 10 dias de carência aplicada por middleware que responde 402 e leva à tela de inadimplência | Proposto (D-006 a D-009) |
| 0014 | Deploy, observabilidade e infraestrutura como código | VPS + Caddy, GHCR, staging → produção, Sentry, Terraform (como na referência) | Proposto |
| 0015 | Autorização por permissões com ponto único de checagem | Permissão = chave `<área>.<ação>` declarada por cada módulo em `Contracts`; casos de uso chamam `Authorizer::check(usuário, permissão, recurso?)`; v1 = catálogo completo concedido a todos por padrão, restrição por usuário feita pelo titular ou por Profissionais, titular com todas; perfis e escopo entram depois sem mudar os casos de uso (PRD-001 §2.3 e §2.4) | Proposto |
| 0016 | Backoffice isolado, restrito por senha e IP | Subdomínio próprio, guard e tabela de operadores próprios, lista de IPs autorizados checada no Caddy **e** em middleware (falha fechada), `TRUSTED_PROXIES` explícito, operadores criados só por comando, auditoria imutável, sem acesso a dados clínicos (teste de arquitetura) — PRD-008 | Proposto |

## Questões técnicas já identificadas

- **Next.js ou SPA Vite (ADR-0006)?** A referência usa Next.js por causa das páginas públicas com SSR (loja). Aqui, quase tudo é autenticado; as páginas públicas são a anamnese online, a aceitação de convite e o site com planos e cadastro. O site de planos pode se beneficiar de SSR/SEO, o que pesa a favor do Next.js. As duas opções servem; a decisão fica para a fase técnica.
- **Fuso horário por clínica**: com clínicas em fusos diferentes, "hoje" (atrasos, painel, agenda) depende do fuso da clínica, nunca do servidor. Isso entra no `Clock` do Shared kernel.

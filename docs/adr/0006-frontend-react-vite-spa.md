# ADR-0006 — Front-end React com Vite (SPA) e site público estático

- **Status:** Aceito
- **Data:** 2026-12-09
- **Decisão do dono do produto:** D-025 (Vite em vez de Next.js)
- **RNs relacionadas:** RN-IAM-018, RN-IAM-029, RN-ASS-020 a RN-ASS-029, RN-PRO-016

## Contexto

A referência usa Next.js porque a loja dela tem páginas públicas que precisam de SSR e SEO. Aqui o cenário é outro:

- **quase tudo é autenticado** (agenda, prontuário, financeiro, relatórios), sem necessidade de SEO;
- as páginas públicas são poucas: o **site de planos e cadastro** (PRD-009), o **link de anamnese** (RN-PRO-016) e a **aceitação de convite** (RN-IAM-010);
- a API é a única porta de entrada (ADR-0002); o servidor do front não precisa chamar a API.

Next.js traria um servidor Node em produção, proxy em Route Handlers e CSP com nonce por requisição, sem ganho para telas autenticadas.

## Decisão

1. **Dois builds Vite + React + TypeScript**, num workspace npm em `frontend/`:

   | Pacote | Endereço | O que é |
   |---|---|---|
   | `frontend/app` | `app.<dominio>` | SPA da aplicação, incluindo as rotas públicas de anamnese e convite |
   | `frontend/site` | `www.<dominio>` | Site de planos e cadastro: páginas HTML geradas no build (multi-page), com JavaScript só no formulário de cadastro |
   | `frontend/packages/api-client` | — | Cliente tipado gerado do OpenAPI (`openapi-typescript` + `openapi-fetch`) e o tipo `ApiError` a partir do `problem+json` |
   | `frontend/packages/ui` | — | Componentes e tokens visuais compartilhados |

2. **Mesma origem, sem CORS:** em produção, o Caddy serve os arquivos estáticos e encaminha `/api/v1` e `/sanctum/csrf-cookie` para o backend **no mesmo endereço** (`app.<dominio>`; no site, só `/api/v1/public/*`). Em desenvolvimento, o servidor do Vite faz o mesmo proxy. Não existe servidor Node em produção.
3. **Sessão:** Sanctum em modo SPA, por cookie de sessão + CSRF (`XSRF-TOKEN`), `SameSite=Lax`, `Secure`, `HttpOnly`; nenhum token guardado em `localStorage`. Expiração por inatividade de 4 h (RN-IAM-018) é do servidor; a SPA trata 401 levando ao login e 402 levando à tela de inadimplência (RN-ASS-062).
4. **Bibliotecas** (versões exatas fixadas no início da fase 1, conforme a política do ADR-0005):

   | Papel | Escolha |
   |---|---|
   | Roteamento | TanStack Router (rotas tipadas) |
   | Dados do servidor | TanStack Query sobre o `api-client` |
   | Formulários | React Hook Form; erros vêm de `violations[]` da API, mapeados por `field` e traduzidos por `code` |
   | Estilo | Tailwind CSS, tokens no `@theme` |
   | Testes | Vitest + Testing Library; Playwright para E2E (ADR-0003) |
   | Lint | ESLint + `tsc --noEmit` |

5. **Regras de tela, não de negócio:** o front esconde ações conforme `GET /me/permissions` (RN-IAM-029) e valida formato para dar resposta rápida, mas a decisão é sempre da API. Mensagens saem de um mapa por `code` de erro.
6. **Segurança do navegador:** como os arquivos são estáticos e não há script inline, a CSP é fixa e estrita: `default-src 'self'; script-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'`, servida pelo Caddy. Arquivos de exame abrem por URL assinada de curta duração (ADR-0007), nunca por caminho público (S-04).
7. **Versões exatas:** `.npmrc` com `save-exact` e `engine-strict`, `package-lock.json` versionado, `npm ci` na CI.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Next.js (App Router), como na referência | SSR/SEO não são necessários nas telas autenticadas; exigiria servidor Node em produção, proxy em Route Handlers e CSP com nonce por requisição. Fica como opção para o site público se um dia ele precisar de conteúdo dinâmico com SEO forte |
| Uma só SPA para aplicação e site | O site ficaria sem HTML para buscadores e carregaria o JavaScript da aplicação inteira para quem só quer ver os planos |
| Inertia.js + React | Acopla o front ao Laravel e às rotas web, contra a API única do ADR-0002 |
| React Router em vez de TanStack Router | Funciona, mas as rotas e parâmetros tipados do TanStack Router pegam mais erros no `tsc` |
| Token Bearer no `localStorage` | Exposto a XSS; cookie `HttpOnly` de mesma origem é mais seguro e é o modo SPA nativo do Sanctum |

## Consequências

- **Positivas:** produção sem servidor Node (só arquivos estáticos atrás do Caddy); CSP estrita simples; build e testes rápidos; contrato da API quebrando o `tsc` em vez de quebrar em produção.
- **Negativas / custos:** primeira carga da aplicação maior que com SSR (mitigada por divisão de código por rota); o site público gerado no build precisa de novo deploy para mudar texto; os planos e preços são lidos da API no carregamento da página.
- **Passa a ser obrigatório:** toda chamada à API passa pelo `api-client` gerado; nenhuma URL de API montada à mão; nenhuma regra de negócio só no front.

## Conformidade

- `make ci` roda ESLint, `tsc --noEmit`, Vitest, `vite build` dos dois pacotes e Playwright.
- ESLint: proibido `fetch` direto fora de `packages/api-client`; proibido `localStorage` para dados de sessão.
- CI: o OpenAPI é regenerado (`make openapi`) e o `api-client` é gerado dele antes do `tsc`; divergência quebra o build.
- E2E: a resposta da aplicação traz a CSP esperada; login, 401 e 402 levam às telas certas.

# Front-end image (ADR-0005 §3, ADR-0006). Build context: ./frontend.
# Stages: dev (Vite, code bind-mounted) -> ci (code and dependencies inside)
#         -> build (vite build) -> prod (static files only, nginx) and e2e (Playwright).
# Tags are exact; versions are recorded in docs/PROGRESS.md.

FROM node:26.13.1-alpine3.24 AS base
WORKDIR /app
ENV npm_config_update_notifier=false

# Local: the workspace is bind-mounted and runs as the host user (compose `user`).
FROM base AS dev
ENV HOME=/tmp
CMD ["npm", "run", "dev", "-w", "@odontoapp/app"]

# CI: no bind mount. Manifests first, so `npm ci` is cached until they change.
FROM base AS ci
COPY package.json package-lock.json .npmrc ./
COPY app/package.json app/
COPY site/package.json site/
COPY packages/api-client/package.json packages/api-client/
COPY packages/ui/package.json packages/ui/
COPY e2e/package.json e2e/
RUN npm ci
COPY . .

FROM ci AS build
RUN npm run build

# Production: only the built files, behind nginx with the fixed CSP (ADR-0006 §2 and §6).
# No Node in production.
FROM nginx:1.30.7-alpine3.24 AS prod
COPY --from=frontendconf default.conf /etc/nginx/conf.d/default.conf
COPY --from=frontendconf security-headers.conf /etc/nginx/security-headers.conf
COPY --from=frontendconf backend-proxy.conf /etc/nginx/backend-proxy.conf
COPY --from=build /app/app/dist /usr/share/nginx/html/app
COPY --from=build /app/site/dist /usr/share/nginx/html/site

# E2E: browsers of the Playwright image (same version as @playwright/test).
FROM mcr.microsoft.com/playwright:v1.65.1-noble AS e2e
COPY --from=ci /app /app
WORKDIR /app/e2e
CMD ["npx", "playwright", "test"]

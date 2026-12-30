import { createApiClient, type ApiPaths, type SitePlans } from '@odontoapp/api-client';
import type { SiteApi } from './api';

type Handler = (request: Request) => Response | Promise<Response>;

export const ESSENTIAL = '01936c00-0000-7000-8000-000000000001';
export const CLINIC = '01936c00-0000-7000-8000-000000000002';
export const SIGNUP = '01936c00-0000-7000-8000-0000000000aa';

/** Fictitious plans, as GET /public/plans answers. */
export function sitePlans(meta: Partial<SitePlans['meta']> = {}): SitePlans {
  return {
    data: [
      { plan_id: ESSENTIAL, name: 'Essencial', description: 'Para começar.', price_cents: 19990, billing_period: 'monthly', max_professionals: 1, max_users: 5, max_exam_storage_gb: 20 },
      { plan_id: CLINIC, name: 'Clínica', description: '', price_cents: 399900, billing_period: 'yearly', max_professionals: 6, max_users: null, max_exam_storage_gb: null },
    ],
    meta: { terms_version: 'v1', privacy_version: 'v2', support_email: 'suporte@odontoapp.example', ...meta },
  };
}

export function problem(status: number, code: string, detail: string, violations: { field: string; code: string; message: string }[] = [], headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify({ type: 'about:blank', title: detail, status, detail, code, violations, correlation_id: null }), {
    status,
    headers: { 'Content-Type': 'application/problem+json', ...headers },
  });
}

/** Each "METHOD /path" (after /api/v1/public) answers with its handler; the plans and an easy captcha answer by default. */
export function fakeSite(handlers: Record<string, Handler> = {}): { api: SiteApi; sent: { path: string; body: unknown }[] } {
  const sent: { path: string; body: unknown }[] = [];
  const all: Record<string, Handler> = {
    'GET /plans': () => Response.json(sitePlans()),
    'GET /captcha': () => Response.json({ data: { challenge: 'desafio', difficulty: 1, expires_at: '2027-03-01T12:05:00+00:00' } }),
    ...handlers,
  };
  const transport = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    const request = input instanceof Request ? input : new Request(input, init);
    const path = `${request.method} ${new URL(request.url).pathname.replace('/api/v1/public', '')}`;

    if (request.method === 'POST') {
      sent.push({ path, body: await request.clone().json() });
    }

    return all[path]?.(request) ?? problem(404, 'NOT_FOUND', 'Recurso não encontrado.');
  };

  return { api: createApiClient<ApiPaths>({ baseUrl: 'http://www.test/api/v1', fetch: transport, readCookies: () => '' }), sent };
}

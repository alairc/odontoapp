import { createApiClient, type ApiPaths, type CurrentUser, type SubscriptionStatus } from '@odontoapp/api-client';
import type { AppApi } from './api';

type Handler = (request: Request) => Response | Promise<Response>;

/** An account in order, as most screens find it (GET /subscription/status). */
export const ACTIVE_ACCOUNT: SubscriptionStatus = { status: 'active', trial: null, overdue: null, sees_invoices: false, payment_instructions: null, support_email: null };

/** Answers every fake API gives unless the test overrides them. */
const defaults: Record<string, Handler> = {
  'GET /sanctum/csrf-cookie': () => new Response(null, { status: 204 }),
  'GET /subscription/status': () => Response.json({ data: ACTIVE_ACCOUNT }),
};

/**
 * API client for tests: each "METHOD /path" (after /api/v1) answers with its
 * handler; any other request is a 404 problem. Requests are recorded.
 * GET /sanctum/csrf-cookie answers 204 by default.
 */
export function fakeApi(handlers: Record<string, Handler>): { api: AppApi; requests: Request[] } {
  const requests: Request[] = [];
  const transport = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    const request = input instanceof Request ? input : new Request(input, init);
    requests.push(request);
    const path = new URL(request.url).pathname.replace(/^\/api\/v1/, '');
    const handler = handlers[`${request.method} ${path}`] ?? defaults[`${request.method} ${path}`];

    return handler ? handler(request) : problem(404, 'NOT_FOUND', 'Recurso não encontrado.');
  };

  return {
    api: createApiClient<ApiPaths>({ baseUrl: 'http://app.test/api/v1', fetch: transport, readCookies: () => '' }),
    requests,
  };
}

export function problem(
  status: number,
  code: string,
  title: string,
  violations: { field: string; code: string; message: string }[] = [],
  headers: Record<string, string> = {},
): Response {
  return new Response(
    JSON.stringify({ type: 'about:blank', title, status, detail: title, code, violations, correlation_id: '0193b4c2-7e10-7a3f-9c1d-2e3f4a5b6c7d' }),
    { status, headers: { 'Content-Type': 'application/problem+json', ...headers } },
  );
}

/** JSON body of a recorded request. */
export async function bodyOf(request: Request | undefined): Promise<unknown> {
  return request ? request.clone().json() : undefined;
}

/** Fictitious users of the prototypes. */
export const MARIA: CurrentUser = {
  id: '0193b4c2-0000-7000-8000-000000000001',
  name: 'Dra. Maria Teles',
  email: 'maria.teles@exemplo.com',
  kind: 'professional',
  titular: true,
  agenda_color: 'dark_green',
  cro: { number: '12345', state: 'SP' },
  clinic: { id: '0193b4c2-0000-7000-8000-0000000000c1', name: 'Clínica Sorriso Vivo' },
};

export const JULIANA: CurrentUser = {
  ...MARIA,
  id: '0193b4c2-0000-7000-8000-000000000003',
  name: 'Juliana Prado',
  email: 'juliana.prado@exemplo.com',
  kind: 'collaborator',
  titular: false,
  agenda_color: null,
  cro: null,
};

export function meResponse(user: CurrentUser): Handler {
  return () => Response.json({ data: user, meta: { time_zone: 'America/Sao_Paulo' } });
}

import createClient, { type Client, type Middleware } from 'openapi-fetch';
import { ApiError } from './problem';

/**
 * The only way the front calls the API (ADR-0006 §1 and Conformidade): same
 * origin, session cookie (Sanctum SPA), never a token in localStorage. Every
 * answer that is not 2xx becomes an ApiError, so TanStack Query sees it as a
 * failure. `Paths` comes from the generated OpenAPI types (first endpoint).
 */
export const API_BASE_URL = '/api/v1';

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);

/** Value of the XSRF-TOKEN cookie set by /sanctum/csrf-cookie, if any. */
export function xsrfToken(cookies: string): string | null {
  for (const part of cookies.split(';')) {
    const [name, ...value] = part.trim().split('=');

    if (name === 'XSRF-TOKEN') {
      return decodeURIComponent(value.join('='));
    }
  }

  return null;
}

export function sessionMiddleware(readCookies: () => string): Middleware {
  return {
    onRequest({ request }) {
      request.headers.set('Accept', 'application/json');

      const token = SAFE_METHODS.has(request.method) ? null : xsrfToken(readCookies());

      if (token !== null) {
        request.headers.set('X-XSRF-TOKEN', token);
      }

      return request;
    },
    async onResponse({ response }) {
      if (!response.ok) {
        throw await ApiError.fromResponse(response);
      }

      return response;
    },
  };
}

export interface ApiClientOptions {
  baseUrl?: string;
  fetch?: typeof globalThis.fetch;
  readCookies?: () => string;
}

/** Sanctum route that sets the XSRF-TOKEN cookie, beside /api/v1 (ADR-0006 §2). */
export const CSRF_COOKIE_PATH = '/sanctum/csrf-cookie';

// eslint-disable-next-line @typescript-eslint/no-empty-object-type -- openapi-fetch's own constraint
export type SessionClient<Paths extends {}> = Client<Paths> & {
  /** Asks for the XSRF-TOKEN cookie; call it before a login or any first request that changes state. */
  prepareSession(): Promise<void>;
};

// eslint-disable-next-line @typescript-eslint/no-empty-object-type -- openapi-fetch's own constraint
export function createApiClient<Paths extends {}>(options: ApiClientOptions = {}): SessionClient<Paths> {
  const baseUrl = options.baseUrl ?? API_BASE_URL;
  const send = options.fetch ?? ((input: RequestInfo | URL, init?: RequestInit) => globalThis.fetch(input, init));
  const client = createClient<Paths>({
    baseUrl,
    credentials: 'same-origin',
    ...(options.fetch ? { fetch: options.fetch } : {}),
  });

  client.use(sessionMiddleware(options.readCookies ?? (() => document.cookie)));

  const prepareSession = async (): Promise<void> => {
    const url = baseUrl.replace(/\/api\/v1\/?$/, '') + CSRF_COOKIE_PATH;
    const response = await send(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

    if (!response.ok) {
      throw await ApiError.fromResponse(response);
    }
  };

  return Object.assign(client, { prepareSession });
}

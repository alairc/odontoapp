import { describe, expect, it } from 'vitest';
import { createApiClient, xsrfToken } from './client';
import { ApiError, UNEXPECTED_RESPONSE, isApiError } from './problem';

/** Minimal OpenAPI-like paths, standing for the generated types. */
interface TestPaths {
  '/records/{id}': {
    parameters: { query?: never; header?: never; path: { id: string }; cookie?: never };
    get: {
      parameters: { query?: never; header?: never; path: { id: string }; cookie?: never };
      requestBody?: never;
      responses: { 200: { headers: Record<string, unknown>; content: { 'application/json': { id: string } } } };
    };
    delete: {
      parameters: { query?: never; header?: never; path: { id: string }; cookie?: never };
      requestBody?: never;
      responses: { 204: { headers: Record<string, unknown>; content?: never } };
    };
  };
}

function recordingFetch(response: () => Response) {
  const requests: Request[] = [];
  const fetch = (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
    requests.push(input instanceof Request ? input : new Request(input, init));

    return Promise.resolve(response());
  };

  return { fetch, requests };
}

const problem = {
  type: 'about:blank',
  title: 'Dados inválidos',
  status: 422,
  detail: 'Há dados inválidos. Corrija os campos indicados.',
  code: 'VALIDATION_FAILED',
  violations: [
    { field: 'cpf', code: 'CPF_INVALID', message: 'CPF inválido.' },
    { field: 'name', code: 'REQUIRED', message: 'Informe o nome.' },
    { field: 'cpf', code: 'CPF_TAKEN', message: 'CPF já cadastrado.' },
  ],
  correlation_id: '0193b4c2-7e10-7a3f-9c1d-2e3f4a5b6c7d',
};

function problemResponse(body: unknown, status = 422, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/problem+json', ...headers },
  });
}

describe('ADR-0006: api-client', () => {
  it('ADR-0006: calls /api/v1 on the same origin, with the session cookie and Accept JSON', async () => {
    const { fetch, requests } = recordingFetch(() => Response.json({ id: 'r1' }));
    const client = createApiClient<TestPaths>({ baseUrl: 'http://app.test/api/v1', fetch, readCookies: () => '' });

    const { data } = await client.GET('/records/{id}', { params: { path: { id: 'r1' } } });

    expect(data).toEqual({ id: 'r1' });
    expect(requests[0]?.url).toBe('http://app.test/api/v1/records/r1');
    expect(requests[0]?.credentials).toBe('same-origin');
    expect(requests[0]?.headers.get('Accept')).toBe('application/json');
  });

  it('ADR-0006: a request that changes state carries the XSRF-TOKEN cookie as X-XSRF-TOKEN', async () => {
    const { fetch, requests } = recordingFetch(() => new Response(null, { status: 204 }));
    const client = createApiClient<TestPaths>({
      baseUrl: 'http://app.test/api/v1',
      fetch,
      readCookies: () => 'laravel_session=abc; XSRF-TOKEN=eyJpdiI6%3D%3D',
    });

    await client.DELETE('/records/{id}', { params: { path: { id: 'r1' } } });
    await client.GET('/records/{id}', { params: { path: { id: 'r1' } } }).catch(() => null);

    expect(requests[0]?.headers.get('X-XSRF-TOKEN')).toBe('eyJpdiI6==');
    expect(requests[1]?.headers.has('X-XSRF-TOKEN')).toBe(false);
  });

  it('ADR-0006: without the XSRF-TOKEN cookie, no X-XSRF-TOKEN header is sent', async () => {
    const { fetch, requests } = recordingFetch(() => new Response(null, { status: 204 }));
    const client = createApiClient<TestPaths>({ baseUrl: 'http://app.test/api/v1', fetch, readCookies: () => 'other=1' });

    await client.DELETE('/records/{id}', { params: { path: { id: 'r1' } } });

    expect(requests[0]?.headers.has('X-XSRF-TOKEN')).toBe(false);
  });

  it('ADR-0002: a problem+json answer becomes an ApiError with code, every violation and the correlation ID', async () => {
    const { fetch } = recordingFetch(() => problemResponse(problem));
    const client = createApiClient<TestPaths>({ baseUrl: 'http://app.test/api/v1', fetch, readCookies: () => '' });

    const error: unknown = await client.GET('/records/{id}', { params: { path: { id: 'r1' } } }).catch((e: unknown) => e);

    expect(isApiError(error)).toBe(true);
    const apiError = error as ApiError;
    expect(apiError.status).toBe(422);
    expect(apiError.code).toBe('VALIDATION_FAILED');
    expect(apiError.message).toBe('Há dados inválidos. Corrija os campos indicados.');
    expect(apiError.correlationId).toBe('0193b4c2-7e10-7a3f-9c1d-2e3f4a5b6c7d');
    expect(apiError.violations).toHaveLength(3);
    expect(apiError.violationsOf('cpf').map((v) => v.code)).toEqual(['CPF_INVALID', 'CPF_TAKEN']);
    expect(apiError.violationsOf('email')).toEqual([]);
  });

  it('ADR-0002: 401 and 402 arrive as ApiError with their status, for the screens to react', async () => {
    for (const [status, code] of [
      [401, 'UNAUTHENTICATED'],
      [402, 'PAYMENT_REQUIRED'],
    ] as const) {
      const { fetch } = recordingFetch(() =>
        problemResponse({ ...problem, status, code, title: 'x', detail: null, violations: [] }, status),
      );
      const client = createApiClient<TestPaths>({ baseUrl: 'http://app.test/api/v1', fetch, readCookies: () => '' });

      const error = (await client.GET('/records/{id}', { params: { path: { id: 'r1' } } }).catch((e: unknown) => e)) as ApiError;

      expect([error.status, error.code, error.message]).toEqual([status, code, 'x']);
    }
  });
});

describe('ADR-0002: ApiError.fromResponse', () => {
  it('RN-IAM-020: a 403 FORBIDDEN tells which permission is missing, through reasons[]', async () => {
    const error = await ApiError.fromResponse(
      problemResponse(
        {
          ...problem,
          status: 403,
          code: 'FORBIDDEN',
          title: 'Acesso negado',
          violations: [],
          reasons: [{ code: 'MISSING_PERMISSION', message: 'Falta a permissão “Convidar usuários”.', missing_permission: 'users.create' }],
        },
        403,
      ),
    );

    expect(error.reasons).toHaveLength(1);
    expect(error.missingPermission()).toBe('users.create');
  });

  it('ADR-0002: a problem without reasons has none, and no missing permission', async () => {
    const error = await ApiError.fromResponse(problemResponse(problem));

    expect([error.reasons, error.missingPermission()]).toEqual([[], null]);
  });

  it('ADR-0002: an error that is not problem+json keeps the status, with UNEXPECTED_RESPONSE and the header correlation ID', async () => {
    const response = new Response('<html>Bad Gateway</html>', {
      status: 502,
      statusText: 'Bad Gateway',
      headers: { 'Content-Type': 'text/html', 'X-Correlation-Id': 'abc' },
    });

    const error = await ApiError.fromResponse(response);

    expect([error.status, error.code, error.title, error.correlationId, error.violations]).toEqual([
      502,
      UNEXPECTED_RESPONSE,
      'Bad Gateway',
      'abc',
      [],
    ]);
  });

  it('ADR-0002: a problem+json body that is not a problem, or is not JSON, is treated as unexpected', async () => {
    const notProblem = await ApiError.fromResponse(problemResponse({ message: 'x' }, 500));
    const notJson = await ApiError.fromResponse(
      new Response('{', { status: 500, headers: { 'Content-Type': 'application/problem+json' } }),
    );
    const nullBody = await ApiError.fromResponse(problemResponse(null, 500));

    expect([notProblem.code, notJson.code, nullBody.code]).toEqual([UNEXPECTED_RESPONSE, UNEXPECTED_RESPONSE, UNEXPECTED_RESPONSE]);
    expect(notJson.title).toBe('Erro inesperado');
  });

  it('ADR-0002: the body correlation ID wins; the header fills it when the body has none', async () => {
    const fromBody = await ApiError.fromResponse(problemResponse(problem, 422, { 'X-Correlation-Id': 'header' }));
    const fromHeader = await ApiError.fromResponse(
      problemResponse({ ...problem, correlation_id: null }, 422, { 'X-Correlation-Id': 'header' }),
    );

    expect([fromBody.correlationId, fromHeader.correlationId]).toEqual([problem.correlation_id, 'header']);
  });

  it('ADR-0002: isApiError tells an ApiError from any other failure', () => {
    expect(isApiError(new TypeError('Failed to fetch'))).toBe(false);
    expect(isApiError(null)).toBe(false);
  });
});

describe('ADR-0006: xsrfToken', () => {
  it('ADR-0006: reads and decodes only the XSRF-TOKEN cookie', () => {
    expect(xsrfToken('a=1; XSRF-TOKEN=x%3Dy=z; b=2')).toBe('x=y=z');
    expect(xsrfToken('MY-XSRF-TOKEN=no')).toBeNull();
    expect(xsrfToken('')).toBeNull();
  });
});

describe('ADR-0006: prepareSession', () => {
  it('ADR-0006: asks /sanctum/csrf-cookie on the same origin, beside /api/v1, with the session cookie', async () => {
    const { fetch, requests } = recordingFetch(() => new Response(null, { status: 204 }));
    const client = createApiClient<TestPaths>({ baseUrl: 'http://app.test/api/v1', fetch, readCookies: () => '' });

    await client.prepareSession();

    expect(requests[0]?.url).toBe('http://app.test/sanctum/csrf-cookie');
    expect(requests[0]?.method).toBe('GET');
    expect(requests[0]?.credentials).toBe('same-origin');
  });

  it('ADR-0006: a failure to get the cookie arrives as ApiError', async () => {
    const { fetch } = recordingFetch(() => problemResponse({ ...problem, status: 503, code: 'UNAVAILABLE', violations: [] }, 503));
    const client = createApiClient<TestPaths>({ baseUrl: 'http://app.test/api/v1', fetch, readCookies: () => '' });

    await expect(client.prepareSession()).rejects.toMatchObject({ status: 503, code: 'UNAVAILABLE' });
  });
});

describe('RN-IAM-017: Retry-After', () => {
  it('RN-IAM-017: a blocked login (429) tells how many seconds to wait', async () => {
    const error = await ApiError.fromResponse(
      problemResponse({ ...problem, status: 429, code: 'TOO_MANY_REQUESTS', violations: [] }, 429, { 'Retry-After': '42' }),
    );

    expect(error.retryAfter).toBe(42);
  });

  it('RN-IAM-017: without a Retry-After in seconds, there is no wait to show', async () => {
    const dated = await ApiError.fromResponse(problemResponse(problem, 429, { 'Retry-After': 'Wed, 16 Dec 2026 12:00:00 GMT' }));
    const unexpected = await ApiError.fromResponse(new Response('x', { status: 429, headers: { 'Retry-After': '7' } }));

    expect(dated.retryAfter).toBeNull();
    expect(unexpected.retryAfter).toBe(7);
  });
});

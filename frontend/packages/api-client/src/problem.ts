/**
 * Errors of the API (ADR-0002 §3): application/problem+json with a stable `code`,
 * every violation at once, the reasons of a refusal and the correlation ID. The screen translates by `code`,
 * never by the text (docs/api/erros.md).
 */
export interface Violation {
  field: string;
  code: string;
  message: string;
}

/** Why an operation was refused, such as the missing permission of a 403 (RN-IAM-020). */
export interface Reason {
  code: string;
  message: string;
  [detail: string]: string;
}

export interface Problem {
  type: string;
  title: string;
  status: number;
  detail: string | null;
  code: string;
  reasons?: Reason[];
  violations: Violation[];
  correlation_id: string | null;
}

export const PROBLEM_CONTENT_TYPE = 'application/problem+json';

/** Code for an error answer that is not problem+json (a proxy page, for instance). */
export const UNEXPECTED_RESPONSE = 'UNEXPECTED_RESPONSE';

export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly title: string;
  readonly detail: string | null;
  readonly reasons: readonly Reason[];
  readonly violations: readonly Violation[];
  readonly correlationId: string | null;
  /** Seconds the Retry-After header asks to wait (429 of a blocked login), if any. */
  readonly retryAfter: number | null;

  constructor(problem: Problem, retryAfter: number | null = null) {
    super(problem.detail ?? problem.title);
    this.name = 'ApiError';
    this.status = problem.status;
    this.code = problem.code;
    this.title = problem.title;
    this.detail = problem.detail;
    this.reasons = problem.reasons ?? [];
    this.violations = problem.violations;
    this.correlationId = problem.correlation_id;
    this.retryAfter = retryAfter;
  }

  /** Violations of one field, for the form (React Hook Form maps them by `field`). */
  violationsOf(field: string): Violation[] {
    return this.violations.filter((violation) => violation.field === field);
  }

  /** The permission a 403 FORBIDDEN says is missing, if any. */
  missingPermission(): string | null {
    return this.reasons.find((reason) => reason.code === 'MISSING_PERMISSION')?.missing_permission ?? null;
  }

  static async fromResponse(response: Response): Promise<ApiError> {
    const correlationId = response.headers.get('X-Correlation-Id');
    const retryAfter = /^\d+$/.test(response.headers.get('Retry-After') ?? '') ? Number(response.headers.get('Retry-After')) : null;
    const contentType = response.headers.get('Content-Type') ?? '';

    if (contentType.startsWith(PROBLEM_CONTENT_TYPE)) {
      const body: unknown = await response.json().catch(() => null);

      if (isProblem(body)) {
        return new ApiError({ ...body, correlation_id: body.correlation_id ?? correlationId }, retryAfter);
      }
    }

    return new ApiError({
      type: 'about:blank',
      title: response.statusText || 'Erro inesperado',
      status: response.status,
      detail: null,
      code: UNEXPECTED_RESPONSE,
      violations: [],
      correlation_id: correlationId,
    }, retryAfter);
  }
}

export function isApiError(error: unknown): error is ApiError {
  return error instanceof ApiError;
}

function isProblem(body: unknown): body is Problem {
  if (typeof body !== 'object' || body === null) {
    return false;
  }

  const candidate = body as Record<string, unknown>;

  return (
    typeof candidate.status === 'number' &&
    typeof candidate.code === 'string' &&
    typeof candidate.title === 'string' &&
    Array.isArray(candidate.violations)
  );
}

import { ApiError } from '@odontoapp/api-client';

/** An ApiError as the API would answer it (fictitious correlation ID). */
export function apiError(status: number, code: string): ApiError {
  return new ApiError({
    type: 'about:blank',
    title: 'Erro',
    status,
    detail: null,
    code,
    violations: [],
    correlation_id: '0193b4c2-7e10-7a3f-9c1d-2e3f4a5b6c7d',
  });
}

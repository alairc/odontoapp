import { isApiError } from '@odontoapp/api-client';

/** Failure that is not an answer of the API (no network, server down). */
export const NETWORK_ERROR = 'Não foi possível falar com o servidor. Verifique a conexão e tente de novo.';

/** Every violation of the answer, by field, all at once (ADR-0002): messages of one field join in one line. */
export function fieldErrors(error: unknown): Record<string, string> {
  if (!isApiError(error)) {
    return {};
  }

  const byField: Record<string, string[]> = {};

  for (const violation of error.violations) {
    (byField[violation.field] ??= []).push(violation.message);
  }

  return Object.fromEntries(Object.entries(byField).map(([field, messages]) => [field, messages.join(' ')]));
}

/** "Aguarde 42 segundos" or "Aguarde 2 minutos", from the Retry-After of a 429. */
export function waitText(seconds: number | null): string {
  if (seconds === null || seconds <= 0) {
    return 'Aguarde um pouco';
  }

  if (seconds < 60) {
    return seconds === 1 ? 'Aguarde 1 segundo' : `Aguarde ${seconds} segundos`;
  }

  const minutes = Math.ceil(seconds / 60);

  return minutes === 1 ? 'Aguarde 1 minuto' : `Aguarde ${minutes} minutos`;
}

import { isApiError } from '@odontoapp/api-client';

/** Login screen (RN-IAM-018: the session expires on the server; 401 brings the user here). */
export const LOGIN_PATH = '/entrar' as const;

/** `?sessao=expirada`: the login says the session ended (a 401 after being signed in). */
export interface LoginSearch {
  sessao?: 'expirada';
}

/** Password recovery screen (RN-IAM-035). */
export const RECOVER_PASSWORD_PATH = '/recuperar-senha' as const;

/** Delinquent account screen (RN-ASS-062: 402 from the API). */
export const DELINQUENT_PATH = '/conta-bloqueada' as const;

/** Suspended account screen (RN-BKO-023: 403 ACCOUNT_NOT_ACTIVE, which also ends the session). */
export const SUSPENDED_PATH = '/conta-suspensa' as const;

/**
 * Where an API failure takes the user (ADR-0006 §3). Only the screen reacts
 * here: the decision was the API's.
 */
export type SessionRedirect = typeof LOGIN_PATH | typeof DELINQUENT_PATH | typeof SUSPENDED_PATH;

export function redirectFor(error: unknown): SessionRedirect | null {
  if (!isApiError(error)) {
    return null;
  }

  switch (error.status) {
    case 401:
      return LOGIN_PATH;
    case 402:
      return DELINQUENT_PATH;
    case 403:
      return error.code === 'ACCOUNT_NOT_ACTIVE' ? SUSPENDED_PATH : null;
    default:
      return null;
  }
}

/** Client errors (4xx) do not get better by trying again; network and 5xx get one retry. */
export function shouldRetry(failureCount: number, error: unknown): boolean {
  if (isApiError(error) && error.status >= 400 && error.status < 500) {
    return false;
  }

  return failureCount < 1;
}

import { MutationObserver } from '@tanstack/react-query';
import { describe, expect, it, vi } from 'vitest';
import { createQueryClient } from './queryClient';
import { DELINQUENT_PATH, LOGIN_PATH, SUSPENDED_PATH, redirectFor, shouldRetry } from './session';
import { apiError } from './testing';

describe('ADR-0006: API failures move the screen', () => {
  it.each([
    [401, 'UNAUTHENTICATED', LOGIN_PATH],
    [402, 'ACCOUNT_DELINQUENT', DELINQUENT_PATH],
    [403, 'ACCOUNT_NOT_ACTIVE', SUSPENDED_PATH],
    [403, 'NOT_ALLOWED', null],
    [404, 'NOT_FOUND', null],
    [422, 'VALIDATION_FAILED', null],
    [500, 'INTERNAL_ERROR', null],
  ])('ADR-0006: an API error %i (%s) leads to %s', (status, code, path) => {
    expect(redirectFor(apiError(status, code))).toBe(path);
  });

  it('ADR-0006: a failure that is not an API answer (network) leads nowhere', () => {
    expect(redirectFor(new TypeError('Failed to fetch'))).toBeNull();
    expect(redirectFor({ status: 401 })).toBeNull();
  });

  it('RN-IAM-018: a query that gets 401 takes the user to the login screen', async () => {
    const navigate = vi.fn();
    const client = createQueryClient(navigate);

    await client.fetchQuery({ queryKey: ['me'], queryFn: () => Promise.reject(apiError(401, 'UNAUTHENTICATED')) }).catch(() => null);

    expect(navigate).toHaveBeenCalledExactlyOnceWith(LOGIN_PATH);
  });

  it('RN-ASS-062: a mutation that gets 402 takes the user to the delinquent account screen', async () => {
    const navigate = vi.fn();
    const client = createQueryClient(navigate);
    const mutation = new MutationObserver(client, { mutationFn: () => Promise.reject(apiError(402, 'ACCOUNT_DELINQUENT')) });

    await mutation.mutate().catch(() => null);

    expect(navigate).toHaveBeenCalledExactlyOnceWith(DELINQUENT_PATH);
  });

  it('RN-IAM-005: the login shows the refusal of a suspended account itself', async () => {
    const navigate = vi.fn();
    const client = createQueryClient(navigate);
    const refuse = () => Promise.reject(apiError(403, 'ACCOUNT_NOT_ACTIVE'));

    await new MutationObserver(client, { meta: { login: true }, mutationFn: refuse }).mutate().catch(() => null);
    expect(navigate).not.toHaveBeenCalled();

    await new MutationObserver(client, { mutationFn: refuse }).mutate().catch(() => null);
    expect(navigate).toHaveBeenCalledExactlyOnceWith(SUSPENDED_PATH);
  });

  it('ADR-0006: other errors stay on the screen, for it to show', async () => {
    const navigate = vi.fn();
    const client = createQueryClient(navigate);

    await client.fetchQuery({ queryKey: ['x'], queryFn: () => Promise.reject(apiError(422, 'VALIDATION_FAILED')) }).catch(() => null);

    expect(navigate).not.toHaveBeenCalled();
  });

  it('ADR-0006: queries do not refetch on window focus and mutations never retry', () => {
    const client = createQueryClient(vi.fn());

    expect(client.getDefaultOptions().queries?.refetchOnWindowFocus).toBe(false);
    expect(client.getDefaultOptions().mutations?.retry).toBe(false);
    expect(client.getDefaultOptions().queries?.retry).toBe(shouldRetry);
  });
});

describe('ADR-0006: retries', () => {
  it('ADR-0006: a 4xx answer is never retried', () => {
    for (const status of [400, 401, 402, 404, 409, 422, 499]) {
      expect(shouldRetry(0, apiError(status, 'X'))).toBe(false);
    }
  });

  it('ADR-0006: a network failure or a 5xx is retried once', () => {
    for (const error of [new TypeError('Failed to fetch'), apiError(500, 'INTERNAL_ERROR'), apiError(503, 'UNAVAILABLE')]) {
      expect([shouldRetry(0, error), shouldRetry(1, error)]).toEqual([true, false]);
    }
  });
});

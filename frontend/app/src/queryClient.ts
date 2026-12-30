import { MutationCache, QueryCache, QueryClient } from '@tanstack/react-query';
import { redirectFor, shouldRetry, type SessionRedirect } from './session';

/**
 * TanStack Query over the api-client: a 401, a 402 or a suspended account, from
 * a query or a mutation, moves the screen. The login (`meta.login`) shows the
 * refusal itself.
 */
export function createQueryClient(navigate: (path: SessionRedirect) => void): QueryClient {
  const onError = (error: unknown): void => {
    const path = redirectFor(error);

    if (path !== null) {
      navigate(path);
    }
  };

  return new QueryClient({
    queryCache: new QueryCache({ onError }),
    mutationCache: new MutationCache({
      onError: (error, _variables, _result, mutation) => {
        if (mutation.meta?.login !== true) onError(error);
      },
    }),
    defaultOptions: {
      queries: { retry: shouldRetry, refetchOnWindowFocus: false },
      mutations: { retry: false },
    },
  });
}

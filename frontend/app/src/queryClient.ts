import { MutationCache, QueryCache, QueryClient } from '@tanstack/react-query';
import { redirectFor, shouldRetry, type SessionRedirect } from './session';

/** TanStack Query over the api-client: any 401 or 402, from a query or a mutation, moves the screen. */
export function createQueryClient(navigate: (path: SessionRedirect) => void): QueryClient {
  const onError = (error: unknown): void => {
    const path = redirectFor(error);

    if (path !== null) {
      navigate(path);
    }
  };

  return new QueryClient({
    queryCache: new QueryCache({ onError }),
    mutationCache: new MutationCache({ onError }),
    defaultOptions: {
      queries: { retry: shouldRetry, refetchOnWindowFocus: false },
      mutations: { retry: false },
    },
  });
}

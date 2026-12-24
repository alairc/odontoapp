import { QueryClientProvider } from '@tanstack/react-query';
import { RouterProvider, type RouterHistory } from '@tanstack/react-router';
import { useState } from 'react';
import { ApiProvider, createAppApi, type AppApi } from './api';
import { CURRENT_USER_KEY } from './currentUser';
import { createQueryClient } from './queryClient';
import { createAppRouter } from './router';
import { LOGIN_PATH } from './session';

export function App({ history, api }: { history?: RouterHistory; api?: AppApi }) {
  const [router] = useState(() => createAppRouter(history));
  const [client] = useState(() => api ?? createAppApi());
  const [queryClient] = useState(() => {
    const created = createQueryClient((path) => {
      if (path !== LOGIN_PATH) {
        void router.navigate({ to: path });

        return;
      }

      // A 401 after GET /me had answered means the session ended (RN-IAM-018).
      const signedIn = created.getQueryData(CURRENT_USER_KEY) !== undefined;
      void router.navigate({ to: LOGIN_PATH, search: signedIn ? { sessao: 'expirada' } : {} });
    });

    return created;
  });

  return (
    <ApiProvider api={client}>
      <QueryClientProvider client={queryClient}>
        <RouterProvider router={router} />
      </QueryClientProvider>
    </ApiProvider>
  );
}

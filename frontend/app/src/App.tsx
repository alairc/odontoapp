import { QueryClientProvider } from '@tanstack/react-query';
import { RouterProvider, type RouterHistory } from '@tanstack/react-router';
import { useState } from 'react';
import { ApiProvider, createAppApi, type AppApi } from './api';
import { createQueryClient } from './queryClient';
import { createAppRouter } from './router';

export function App({ history, api }: { history?: RouterHistory; api?: AppApi }) {
  const [router] = useState(() => createAppRouter(history));
  const [client] = useState(() => api ?? createAppApi());
  const [queryClient] = useState(() => createQueryClient((path) => void router.navigate({ to: path })));

  return (
    <ApiProvider api={client}>
      <QueryClientProvider client={queryClient}>
        <RouterProvider router={router} />
      </QueryClientProvider>
    </ApiProvider>
  );
}

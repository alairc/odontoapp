import { QueryClientProvider } from '@tanstack/react-query';
import { RouterProvider, type RouterHistory } from '@tanstack/react-router';
import { useState } from 'react';
import { createQueryClient } from './queryClient';
import { createAppRouter } from './router';

export function App({ history }: { history?: RouterHistory }) {
  const [router] = useState(() => createAppRouter(history));
  const [queryClient] = useState(() => createQueryClient((path) => void router.navigate({ to: path })));

  return (
    <QueryClientProvider client={queryClient}>
      <RouterProvider router={router} />
    </QueryClientProvider>
  );
}

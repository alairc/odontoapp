import { createApiClient, type ApiPaths, type SessionClient } from '@odontoapp/api-client';
import { createContext, useContext, type ReactNode } from 'react';

export type AppApi = SessionClient<ApiPaths>;

const ApiContext = createContext<AppApi | null>(null);

/** The client of the running app: same origin, session cookie (ADR-0006). */
export function createAppApi(): AppApi {
  return createApiClient<ApiPaths>();
}

export function ApiProvider({ api, children }: { api: AppApi; children: ReactNode }) {
  return <ApiContext.Provider value={api}>{children}</ApiContext.Provider>;
}

/** The API client of the screen. Tests give a fake transport through ApiProvider. */
export function useApi(): AppApi {
  const api = useContext(ApiContext);

  if (api === null) {
    throw new Error('useApi fora do ApiProvider.');
  }

  return api;
}

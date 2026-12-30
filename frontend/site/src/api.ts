import { createApiClient, type ApiPaths, type SessionClient, type SitePlans } from '@odontoapp/api-client';

export type SiteApi = SessionClient<ApiPaths>;

/** The site reaches only /api/v1/public, on its own origin (ADR-0006 §2). */
export function createSiteApi(): SiteApi {
  return createApiClient<ApiPaths>();
}

export async function loadPlans(api: SiteApi): Promise<SitePlans> {
  const { data } = await api.GET('/public/plans');

  if (data === undefined) {
    throw new Error('Resposta vazia de /public/plans.');
  }

  return data;
}

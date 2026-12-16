import type { CurrentUser } from '@odontoapp/api-client';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from '@tanstack/react-router';
import { useApi } from './api';
import { LOGIN_PATH } from './session';

export const CURRENT_USER_KEY = ['me'] as const;

/** The signed-in user and their clinic (GET /me). A 401 moves to the login (queryClient). */
export function useCurrentUser() {
  const api = useApi();

  return useQuery({
    queryKey: CURRENT_USER_KEY,
    queryFn: async () => {
      const { data } = await api.GET('/me');

      if (data === undefined) {
        throw new Error('Resposta vazia de /me.');
      }

      return data;
    },
    select: (response) => ({ user: response.data, timeZone: response.meta.time_zone }),
  });
}

/** Ends the session on the server, forgets every cached answer and goes to the login. */
export function useLogout() {
  const api = useApi();
  const queryClient = useQueryClient();
  const navigate = useNavigate();

  return useMutation({
    mutationFn: async () => {
      await api.POST('/auth/logout');
    },
    onSettled: async () => {
      queryClient.clear();
      await navigate({ to: LOGIN_PATH });
    },
  });
}

/** Label of the user's role, as in the prototypes. */
export function roleLabel(user: Pick<CurrentUser, 'kind' | 'titular'>): string {
  if (user.titular) {
    return 'Titular da conta';
  }

  return user.kind === 'professional' ? 'Profissional' : 'Colaborador';
}

/** Up to two initials: first and last name ("Dra. Maria Teles" → "MT"). */
export function initials(name: string): string {
  const words = name
    .split(/\s+/)
    .filter((word) => word !== '' && !/^(dra?|sr|sra)\.?$/i.test(word));
  const first = words[0]?.[0] ?? '';
  const last = words.length > 1 ? (words[words.length - 1]?.[0] ?? '') : '';

  return (first + last).toUpperCase();
}

import type { CatalogProcedure, PriceTable, ProcedureGroup } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useApi } from './api';

/** Catálogo de procedimentos e preços (PRD-005). */
export const PROCEDURES_PATH = '/procedimentos' as const;
export const PRICE_TABLES_KEY = ['price-tables'] as const;
export const PROCEDURE_GROUPS_KEY = ['procedure-groups'] as const;
export const PROCEDURES_KEY = ['procedures'] as const;
export const proceduresKey = (tableId: string) => [...PROCEDURES_KEY, tableId] as const;

/** The largest price the server takes (Price::MAX_CENTS). */
export const MAX_PRICE_CENTS = 999_999_999;

/** The price tables of the clinic, Particular first, inactive ones included (RN-CAT-003). */
export function usePriceTables() {
  const api = useApi();

  return useQuery({
    queryKey: PRICE_TABLES_KEY,
    queryFn: async (): Promise<PriceTable[]> => {
      const { data } = await api.GET('/price-tables');
      if (data === undefined) throw new Error('Resposta vazia das tabelas de preço.');

      return [...data.data].sort((a, b) => Number(b.particular) - Number(a.particular));
    },
  });
}

/** The procedure groups of the clinic (RN-CAT-001). */
export function useProcedureGroups() {
  const api = useApi();

  return useQuery({
    queryKey: PROCEDURE_GROUPS_KEY,
    queryFn: async (): Promise<ProcedureGroup[]> => {
      const { data } = await api.GET('/procedure-groups');
      if (data === undefined) throw new Error('Resposta vazia dos grupos.');

      return data.data;
    },
  });
}

/**
 * Every procedure, inactive ones included, with its price in the table
 * (RN-CAT-015). The screen filters on the client: the catalog of a clinic is
 * a few hundred lines at most (T-267).
 */
export function useProcedures(tableId: string | undefined) {
  const api = useApi();

  return useQuery({
    queryKey: proceduresKey(tableId ?? ''),
    enabled: tableId !== undefined,
    queryFn: async (): Promise<CatalogProcedure[]> => {
      const { data } = await api.GET('/procedures', { params: { query: { inactive: '1', table_id: tableId } } });
      if (data === undefined) throw new Error('Resposta vazia dos procedimentos.');

      return data.data;
    },
  });
}

/** "R$ 1.234,56" */
export function brl(cents: number): string {
  const sign = cents < 0 ? '−' : '';
  const value = Math.abs(cents);
  const reais = Math.floor(value / 100).toLocaleString('pt-BR');

  return `${sign}R$ ${reais},${String(value % 100).padStart(2, '0')}`;
}

/** "1.234,56" for an input field. */
export function moneyInput(cents: number | null | undefined): string {
  return cents === null || cents === undefined ? '' : brl(cents).replace('R$ ', '');
}

/**
 * The cents of what was typed ("220", "220,5", "1.234,56", "R$ 90,00"), null
 * when empty, or undefined when it is not a price.
 */
export function parseMoney(text: string): number | null | undefined {
  const clean = text.replace(/R\$/i, '').replace(/\s/g, '');
  if (clean === '') return null;
  if (!/^\d{1,3}(\.\d{3})*(,\d{1,2})?$|^\d+(,\d{1,2})?$/.test(clean)) return undefined;
  const [whole = '0', fraction = ''] = clean.replace(/\./g, '').split(',');
  const cents = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));

  return cents > MAX_PRICE_CENTS ? undefined : cents;
}

/** Lowercase without accents, to search as the server does. */
export function folded(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase();
}

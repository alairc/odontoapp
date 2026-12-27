import { describe, expect, it } from 'vitest';
import { accountQuery, monthLabel, NO_FILTERS, periodRange, recentMonths } from './planAccounts';

describe('RN-FIN-023: filters of the list of plans', () => {
  it('RN-FIN-023: the months offered are the current one and the two before, across the year', () => {
    expect(recentMonths('2026-12-09')).toEqual(['2026-12', '2026-11', '2026-10']);
    expect(recentMonths('2027-01-31')).toEqual(['2027-01', '2026-12', '2026-11']);
    expect(monthLabel('2026-11')).toBe('Novembro de 2026');
  });

  it('RN-FIN-023: a month goes from its first to its last day', () => {
    expect(periodRange({ period: '2028-02', from: '', to: '' })).toEqual({ from: '2028-02-01', to: '2028-02-29' });
    expect(periodRange({ period: '2026-12', from: '', to: '' })).toEqual({ from: '2026-12-01', to: '2026-12-31' });
    expect(periodRange({ period: 'custom', from: '', to: '2026-11-15' })).toEqual({ to: '2026-11-15' });
  });

  it('RN-FIN-023: only what was filled goes to the server, the number without "#"', () => {
    expect(accountQuery(NO_FILTERS)).toEqual({});
    expect(accountQuery({ ...NO_FILTERS, dateOf: 'paid', period: 'custom' })).toEqual({});
    expect(accountQuery({ ...NO_FILTERS, search: ' resina ', number: '#2026-014', dateOf: 'paid', period: '2026-11' })).toEqual({
      q: 'resina',
      number: '2026-014',
      period: 'paid',
      from: '2026-11-01',
      to: '2026-11-30',
    });
  });
});

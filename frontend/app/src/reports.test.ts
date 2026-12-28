import type { AttendedPatientsReport } from '@odontoapp/api-client';
import { describe, expect, it } from 'vitest';
import { availableReports, datesText, droppedText, fileNameOf, filterTexts, formOf, overdueLink, overdueQuery, overdueSearch, reportDates, reportQuery, reportsSearch, reportView, savedFilterInput, startForm } from './reports';

const TODAY = '2026-03-31';
const NAMES = { person: () => 'Dr. Rafael Couto', table: () => 'Convênio Bem-Estar' };
const dates = (period: string) => reportDates({ period, from: '', to: '' }, TODAY);

describe('reports', () => {
  it('RN-REL-002 and RN-REL-003: each one sees the reports of their keys, and a professional always the financial ones', () => {
    const keys = (permissions: string[], professional: boolean) => availableReports(permissions, professional).map((report) => report.key);

    expect(keys(['reports.view'], false)).toEqual(['attended_patients', 'birthdays', 'patients_to_return']);
    expect(keys(['reports.financial'], false)).toEqual(['overdue', 'payments']);
    expect(keys([], true)).toEqual(['overdue', 'payments']);
    expect(keys([], false)).toEqual([]);
  });

  it('RN-REL-026: the relative periods follow the day, as on the server', () => {
    expect(dates('current_month')).toEqual({ from: '2026-03-01', to: '2026-03-31' });
    expect(dates('previous_month')).toEqual({ from: '2026-02-01', to: '2026-02-28' });
    expect(dates('last_30_days')).toEqual({ from: '2026-03-02', to: '2026-03-31' });
    expect(dates('2026-04')).toEqual({ from: '2026-04-01', to: '2026-04-30' });
    expect(dates('')).toEqual({});
    expect(reportDates({ period: 'previous_month', from: '', to: '' }, '2026-01-10')).toEqual({ from: '2025-12-01', to: '2025-12-31' });
    expect(reportDates({ period: 'custom', from: '2026-01-02', to: '' }, TODAY)).toEqual({ from: '2026-01-02' });
  });

  it('RN-REL-020 to RN-REL-024: each report is asked only with its own filters', () => {
    const form = { ...startForm('attended_patients', null), person: 'u2', tableId: 't1', method: 'pix', months: 9 };
    const month = { from: '2026-03-01', to: '2026-03-31' };

    expect(reportQuery('overdue', form, TODAY)).toEqual({ responsible: 'u2', price_table_id: 't1', ...month });
    expect(reportQuery('payments', form, TODAY)).toEqual({ responsible: 'u2', payment_method: 'pix', ...month });
    expect(reportQuery('birthdays', form, TODAY)).toEqual({ professional_id: 'u2', insurance: 't1', ...month });
    expect(reportQuery('patients_to_return', form, TODAY)).toEqual({ professional_id: 'u2', months: 9 });
    expect(reportQuery('attended_patients', form, TODAY)).toEqual({ professional_id: 'u2', ...month });
    expect(reportQuery('overdue', startForm('overdue', 'u1'), TODAY)).toEqual({ responsible: 'u1' });
    expect(reportQuery('payments', startForm('payments', null), TODAY)).toEqual({ responsible: 'all', ...month });
    expect(reportQuery('birthdays', startForm('birthdays', 'u1'), TODAY)).toEqual(month);
  });

  it('RN-REL-026: a saved filter keeps the relative period by name, and any other by its dates', () => {
    const start = startForm('payments', null);

    expect(savedFilterInput('payments', 'Do mês', start, TODAY)).toEqual({ report: 'payments', name: 'Do mês', orientation: 'portrait', responsible: 'all', period: 'current_month' });
    expect(savedFilterInput('payments', 'Abril', { ...start, period: '2026-04', orientation: 'landscape' }, TODAY)).toEqual({ report: 'payments', name: 'Abril', orientation: 'landscape', responsible: 'all', from: '2026-04-01', to: '2026-04-30' });
    expect(savedFilterInput('patients_to_return', 'Chamar', startForm('patients_to_return', null), TODAY)).toEqual({ report: 'patients_to_return', name: 'Chamar', orientation: 'portrait', months: 6 });
  });

  it('RN-REL-026: what a filter keeps comes back to the form', () => {
    const start = startForm('payments', 'u1');
    const filters = { responsible: 'all', payment_method: 'pix', from: '2026-03-01', to: '2026-03-31' };

    expect(formOf(filters, start, 'current_month', 'landscape')).toEqual({ ...start, person: 'all', method: 'pix', period: 'current_month', orientation: 'landscape' });
    expect(formOf(filters, start)).toEqual({ ...start, person: 'all', method: 'pix', period: 'custom', from: '2026-03-01', to: '2026-03-31' });
    expect(formOf({}, start)).toEqual({ ...start, period: '' });
    expect(formOf({ professional_id: 'u2', insurance: 't1', months: 3 }, startForm('birthdays', null))).toMatchObject({ person: 'u2', tableId: 't1', months: 3 });
    expect(formOf({ price_table_id: 't2' }, start).tableId).toBe('t2');
  });

  it('RN-REL-010: the filters used are said in words', () => {
    const said = (...args: Parameters<typeof filterTexts>) => filterTexts(...args).map(({ label, value }) => `${label}: ${value}`);

    expect(said('overdue', { responsible: 'all' }, NAMES)).toEqual(['Vencimento: Qualquer data', 'Responsável: Clínica inteira', 'Tabela: Todas']);
    expect(said('overdue', { responsible: 'u2', price_table_id: 't1', from: '2026-03-02' }, NAMES)).toEqual(['Vencimento: desde 02/03/2026', 'Responsável: Dr. Rafael Couto', 'Tabela: Convênio Bem-Estar']);
    expect(said('payments', { responsible: 'all', from: '2026-03-01', to: '2026-03-31' }, NAMES)).toEqual(['Pagamento: Março de 2026', 'Responsável: Clínica inteira', 'Forma: Todas']);
    expect(said('payments', { payment_method: 'pix', to: '2026-03-09' }, NAMES)).toContain('Forma: PIX');
    expect(said('birthdays', { insurance: 'particular' }, NAMES)).toContain('Convênio: Particular');
    expect(said('birthdays', { insurance: 't1' }, NAMES)).toContain('Convênio: Convênio Bem-Estar');
    expect(said('birthdays', {}, NAMES)).toEqual(['Aniversário: Qualquer data', 'Dentista de referência: Todos', 'Convênio: Todos']);
    expect(said('patients_to_return', { months: 1 }, NAMES)).toEqual(['Último atendimento: há 1 mês ou mais', 'Profissional do último atendimento: Todos']);
    expect(datesText({ from: '2026-03-01', to: '2026-03-30' })).toBe('01/03/2026 a 30/03/2026');
    expect(datesText({ to: '2026-03-30' })).toBe('até 30/03/2026');
  });

  it('RN-REL-026: says what left the filter', () => {
    expect(droppedText([])).toBeNull();
    expect(droppedText(['responsible'])).toBe('Um critério saiu do filtro: o profissional não atende mais. O relatório abriu sem ele.');
    expect(droppedText(['professional_id', 'insurance'])).toContain('o profissional não atende mais e a tabela de preço não existe mais');
    expect(droppedText(['price_table_id'])).toContain('a tabela de preço não existe mais');
  });

  it('RN-REL-023: the items show only to whoever may see the plans', () => {
    const page = (items: AttendedPatientsReport['data'][number]['items']): AttendedPatientsReport => ({
      data: [{ patient: { id: 'p1', name: 'Mariana Lopes' }, mobile: '11987654321', professional: { id: 'u9', name: null }, appointments: 2, last_attended_on: '2026-03-09', items }],
      totals: { lines: 1, patients: 1, appointments: 2 },
      meta: { page: 1, per_page: 50, pages: 1, rows: 1, generation_id: 'g1' },
    });
    const view = (items: AttendedPatientsReport['data'][number]['items']) => reportView({ report: 'attended_patients', page: page(items) }, TODAY);

    expect(view(null).columns.map((column) => column.label)).not.toContain('Itens realizados');
    expect(view(null).rows[0]!.cells).toEqual(['Mariana Lopes', '(11) 98765-4321', 'Profissional que não atende mais', '2', '09/03/2026']);
    expect(view([]).rows[0]!.cells.at(-1)).toBe('—');
    expect(view([{ plan_id: 'x', plan_number: '2026-001', description: 'Profilaxia', units: 1 }, { plan_id: 'x', plan_number: '2026-001', description: 'Restauração', units: 2 }]).rows[0]!.cells.at(-1)).toBe('1 × Profilaxia; 2 × Restauração');
  });

  it('RN-REL-020: the complete report opens from the link with the same filters and generation', () => {
    const query = { responsible: 'all', price_table_id: 't1', from: '2026-03-01', to: '2026-03-31' };
    const link = overdueLink(query, 'g1');

    expect(link).toEqual({ responsavel: 'all', tabela: 't1', de: '2026-03-01', ate: '2026-03-31', geracao: 'g1' });
    expect(overdueQuery(overdueSearch({ ...link, outro: 1 }))).toEqual(query);
    expect(overdueQuery(overdueSearch({ tabela: 't1' }))).toBeNull();
    expect(overdueQuery({ responsavel: 'u1' })).toEqual({ responsible: 'u1' });
  });

  it('RN-REL-022: the link of the dashboard opens only the list to return', () => {
    expect(reportsSearch({ relatorio: 'retorno', profissional: 'u1' })).toEqual({ relatorio: 'retorno', profissional: 'u1' });
    expect(reportsSearch({ relatorio: 'outro', profissional: '' })).toEqual({});
  });

  it('RN-REL-010: the file keeps the name the server gives', () => {
    const named = (value: string | null) => new Response(null, value === null ? {} : { headers: { 'Content-Disposition': value } });

    expect(fileNameOf(named('attachment; filename=inadimplentes-2026-03-31.csv'), 'x')).toBe('inadimplentes-2026-03-31.csv');
    expect(fileNameOf(named('inline; filename="a b.pdf"'), 'x')).toBe('a b.pdf');
    expect(fileNameOf(named(null), 'relatorio.pdf')).toBe('relatorio.pdf');
  });
});

import type { CatalogProcedure, PriceTable, ProcedureGroup } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';

const PARTICULAR: PriceTable = { id: 't0', name: 'Particular', active: true, particular: true, version: 1 };
const BEM_ESTAR: PriceTable = { id: 't1', name: 'Convênio Bem-Estar', active: true, particular: false, version: 4 };

const GROUPS: ProcedureGroup[] = [
  { id: 'g1', name: 'Consulta', procedures: 1, version: 1 },
  { id: 'g2', name: 'Endodontia', procedures: 1, version: 2 },
  { id: 'g3', name: 'Radiologia', procedures: 1, version: 1 },
  { id: 'g4', name: 'Laser', procedures: 0, version: 3 },
];

const base = (id: string, group_id: string, name: string, code: string, extra: Partial<CatalogProcedure> = {}): CatalogProcedure => ({
  id,
  group_id,
  name,
  code,
  tuss_code: null,
  active: true,
  version: 1,
  ...extra,
});

const PRICES: Record<string, CatalogProcedure[]> = {
  t0: [
    base('p1', 'g1', 'Consulta inicial', 'CON-01', { price_cents: 15000 }),
    base('p2', 'g2', 'Tratamento de canal, molar', 'END-03', { tuss_code: '81000421', price_cents: 110000, version: 2 }),
    base('p3', 'g3', 'Radiografia periapical', 'RAD-02', { active: false, price_cents: 4000 }),
  ],
  t1: [
    base('p1', 'g1', 'Consulta inicial', 'CON-01', { price_cents: 9000 }),
    base('p2', 'g2', 'Tratamento de canal, molar', 'END-03', { tuss_code: '81000421', price_cents: null, version: 2 }),
    base('p3', 'g3', 'Radiografia periapical', 'RAD-02', { active: false, price_cents: null }),
  ],
};

type Handlers = Parameters<typeof fakeApi>[0];

function renderPage(keys: string[] = ['catalog.manage'], user = MARIA, extra: Handlers = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /price-tables': () => Response.json({ data: [BEM_ESTAR, PARTICULAR] }),
    'GET /procedure-groups': () => Response.json({ data: GROUPS }),
    'GET /procedures': (request) => Response.json({ data: PRICES[new URL(request.url).searchParams.get('table_id') ?? ''] ?? [] }),
    ...extra,
  });
  render(<App history={createMemoryHistory({ initialEntries: ['/configuracoes/procedimentos'] })} api={fake.api} />);

  return fake;
}

const last = (fake: ReturnType<typeof fakeApi>, method: string, path: string) => fake.requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`).at(-1);
const sent = async (fake: ReturnType<typeof fakeApi>, method: string, path: string) => bodyOf(last(fake, method, path));
const rows = async () => within(await screen.findByRole('list', { name: 'Procedimentos' })).getAllByRole('listitem');
const row = async (name: string) => (await rows()).find((item) => item.textContent?.includes(name)) as HTMLElement;
const ok = (data: unknown = {}) => () => Response.json({ data });

describe('RN-CAT-015: procedures and their price in each table', () => {
  it('RN-CAT-015: the Particular table opens first, with each price and situation', async () => {
    const fake = renderPage();

    const tables = await screen.findByRole('group', { name: 'Tabelas de preço' });
    expect(within(tables).getAllByRole('button').map((button) => button.textContent)).toEqual([
      'ParticularPadrãoPadrão da clínica · não pode ser excluída',
      'Convênio Bem-EstarPreços combinados com o convênio',
    ]);
    expect(within(tables).getByRole('button', { name: /^Particular/ })).toHaveAttribute('aria-pressed', 'true');
    expect((await row('Consulta inicial')).textContent).toBe('CON-01Consulta inicialTUSS —ConsultaR$ 150,00AtivoEditar');
    expect((await row('Tratamento de canal')).textContent).toBe('END-03Tratamento de canal, molarTUSS 81000421EndodontiaR$ 1.100,00AtivoEditar');
    expect((await row('Radiografia')).textContent).toBe('RAD-02Radiografia periapicalTUSS —RadiologiaR$ 40,00InativoReativar');
    expect(screen.getByText('Mostrando 1–3 de 3 procedimentos')).toBeInTheDocument();
    const query = new URL((last(fake, 'GET', '/procedures') as Request).url).searchParams;
    expect(Object.fromEntries(query)).toEqual({ inactive: '1', table_id: 't0' });
  });

  it('RN-CAT-015: in an insurance table, a procedure without price shows "Sem preço" and is counted on the card', async () => {
    renderPage();

    await userEvent.click(await screen.findByRole('button', { name: /^Convênio Bem-Estar/ }));
    expect(await screen.findByRole('region', { name: 'Procedimentos da tabela Convênio Bem-Estar' })).toBeInTheDocument();
    expect((await row('Tratamento de canal')).textContent).toBe('END-03Tratamento de canal, molarTUSS 81000421EndodontiaSem preçoFalta preçoDefinir preço');
    expect((await row('Consulta inicial')).textContent).toContain('R$ 90,00');
    expect(screen.getByRole('button', { name: /^Convênio Bem-Estar/ })).toHaveTextContent('1 sem preço');
  });

  it('RN-CAT-002: the search ignores accents and finds by code; group and inactive filter; nothing found offers to clear', async () => {
    renderPage();

    await userEvent.type(await screen.findByRole('searchbox', { name: 'Buscar' }), 'radiografía');
    expect((await rows()).map((item) => item.textContent?.slice(0, 6))).toEqual(['RAD-02']);
    await userEvent.clear(screen.getByRole('searchbox', { name: 'Buscar' }));
    await userEvent.type(screen.getByRole('searchbox', { name: 'Buscar' }), 'end-03');
    expect((await rows()).map((item) => item.textContent?.slice(0, 6))).toEqual(['END-03']);
    await userEvent.clear(screen.getByRole('searchbox', { name: 'Buscar' }));

    await userEvent.selectOptions(screen.getByLabelText('Grupo'), 'Consulta');
    expect((await rows()).map((item) => item.textContent?.slice(0, 6))).toEqual(['CON-01']);
    await userEvent.selectOptions(screen.getByLabelText('Grupo'), 'Radiologia');
    await userEvent.click(screen.getByRole('switch', { name: 'Mostrar inativos' }));
    expect(screen.getByText('Nenhum procedimento encontrado')).toBeInTheDocument();
    expect(screen.getByText('Confira a busca e o grupo, ou ligue "Mostrar inativos".')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Limpar filtros' }));
    expect(await rows()).toHaveLength(3);
    expect(screen.getByRole('switch', { name: 'Mostrar inativos' })).toHaveAttribute('aria-checked', 'true');
  });

  it('RN-CAT-015: "Definir preço" sends the cents; a wrong value is pointed out without asking the server', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'PUT /price-tables/t1/prices/p2': ok({ table_id: 't1', procedure_id: 'p2', price_cents: 72050 }) });

    await userEvent.click(await screen.findByRole('button', { name: /^Convênio Bem-Estar/ }));
    await userEvent.click(within(await row('Tratamento de canal')).getByRole('button', { name: 'Definir preço Tratamento de canal, molar' }));
    const dialog = screen.getByRole('dialog', { name: 'Preço de Tratamento de canal, molar' });
    await userEvent.type(within(dialog).getByLabelText('Preço (R$)'), '720,5x');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar preço' }));
    expect(within(dialog).getByText('Valor inválido. Use, por exemplo, 220,00.')).toBeInTheDocument();
    expect(last(fake, 'PUT', '/price-tables/t1/prices/p2')).toBeUndefined();

    await userEvent.type(within(dialog).getByLabelText('Preço (R$)'), '{Backspace}');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar preço' }));
    expect(await sent(fake, 'PUT', '/price-tables/t1/prices/p2')).toEqual({ price_cents: 72050 });
  });
});

describe('RN-CAT-002: creating and changing procedures', () => {
  it('RN-CAT-002: a new procedure goes with its group, empty code and TUSS as null; violations show on the fields', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'POST /procedures': () =>
        problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [
          { field: 'name', code: 'PROCEDURE_NAME_DUPLICATED', message: 'Já existe um procedimento com este nome.' },
          { field: 'tuss_code', code: 'TUSS_CODE_INVALID', message: 'O TUSS tem só números, até 10.' },
        ]),
    });

    await userEvent.click(await screen.findByRole('button', { name: '+ Novo procedimento' }));
    const dialog = screen.getByRole('dialog', { name: 'Novo procedimento' });
    await userEvent.selectOptions(within(dialog).getByLabelText('Grupo'), 'Endodontia');
    await userEvent.type(within(dialog).getByLabelText('Nome'), 'Tratamento de canal, molar');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Criar procedimento' }));

    expect(await within(dialog).findByText('Já existe um procedimento com este nome.')).toBeInTheDocument();
    expect(within(dialog).getByText('O TUSS tem só números, até 10.')).toBeInTheDocument();
    expect(await sent(fake, 'POST', '/procedures')).toEqual({ group_id: 'g2', name: 'Tratamento de canal, molar', code: null, tuss_code: null, active: true });
  });

  it('RN-CAT-006: editing saves the procedure with its version and the price of the table shown, each only when it changed', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'PUT /procedures/p2': ok(PRICES.t0?.[1]),
      'PUT /price-tables/t0/prices/p2': ok(),
    });

    await userEvent.click(within(await row('Tratamento de canal')).getByRole('button', { name: 'Editar Tratamento de canal, molar' }));
    const dialog = screen.getByRole('dialog', { name: 'Editar Tratamento de canal, molar' });
    expect(within(dialog).getByLabelText('Preço na tabela Particular (R$)')).toHaveValue('1.100,00');
    await userEvent.clear(within(dialog).getByLabelText('Código'));
    await userEvent.type(within(dialog).getByLabelText('Código'), 'END-04');
    await userEvent.clear(within(dialog).getByLabelText('Preço na tabela Particular (R$)'));
    await userEvent.type(within(dialog).getByLabelText('Preço na tabela Particular (R$)'), '1.200');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    expect(await sent(fake, 'PUT', '/procedures/p2')).toEqual({ version: 2, group_id: 'g2', name: 'Tratamento de canal, molar', code: 'END-04', tuss_code: '81000421', active: true });
    expect(await sent(fake, 'PUT', '/price-tables/t0/prices/p2')).toEqual({ price_cents: 120000 });
  });

  it('RN-CAT-006: only the price changed, only the price goes; emptying it takes the price away', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'PUT /price-tables/t0/prices/p1': ok() });

    await userEvent.click(within(await row('Consulta inicial')).getByRole('button', { name: 'Editar Consulta inicial' }));
    const dialog = screen.getByRole('dialog', { name: 'Editar Consulta inicial' });
    await userEvent.clear(within(dialog).getByLabelText('Preço na tabela Particular (R$)'));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar' }));

    expect(await sent(fake, 'PUT', '/price-tables/t0/prices/p1')).toEqual({ price_cents: null });
    expect(last(fake, 'PUT', '/procedures/p1')).toBeUndefined();
  });

  it('RN-CAT-006: "Inativar" in the dialog and "Reativar" in the row change only the situation', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'PUT /procedures/p1': ok(), 'PUT /procedures/p3': ok() });

    await userEvent.click(within(await row('Consulta inicial')).getByRole('button', { name: 'Editar Consulta inicial' }));
    await userEvent.click(within(screen.getByRole('dialog', { name: 'Editar Consulta inicial' })).getByRole('button', { name: 'Inativar' }));
    expect(await sent(fake, 'PUT', '/procedures/p1')).toEqual({ version: 1, group_id: 'g1', name: 'Consulta inicial', code: 'CON-01', tuss_code: null, active: false });

    await userEvent.click(within(await row('Radiografia')).getByRole('button', { name: 'Reativar Radiografia periapical' }));
    expect(await sent(fake, 'PUT', '/procedures/p3')).toEqual({ version: 1, group_id: 'g3', name: 'Radiografia periapical', code: 'RAD-02', tuss_code: null, active: true });
  });

  it('RN-CAT-009: removing a procedure asks first and sends the version seen', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'DELETE /procedures/p1': () => new Response(null, { status: 204 }) });

    await userEvent.click(within(await row('Consulta inicial')).getByRole('button', { name: 'Editar Consulta inicial' }));
    await userEvent.click(within(screen.getByRole('dialog', { name: 'Editar Consulta inicial' })).getByRole('button', { name: 'Excluir' }));
    const confirm = screen.getByRole('alertdialog', { name: 'Excluir Consulta inicial?' });
    await userEvent.click(within(confirm).getByRole('button', { name: 'Excluir procedimento' }));

    expect(await sent(fake, 'DELETE', '/procedures/p1')).toEqual({ version: 1 });
  });
});

describe('RN-CAT-007: price adjustment with preview', () => {
  const PREVIEW = {
    table_id: 't0',
    percent: '10.00',
    items: [
      { procedure_id: 'p1', name: 'Consulta inicial', active: true, before_cents: 15000, after_cents: 16500 },
      { procedure_id: 'p2', name: 'Tratamento de canal, molar', active: true, before_cents: 110000, after_cents: 121000 },
    ],
  };

  it('RN-CAT-007: the server computes before → after; a value may be corrected; the confirmation sends every line', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'POST /price-tables/t0/adjustments/preview': ok(PREVIEW),
      'POST /price-tables/t0/adjustments': ok({ table_id: 't0', percent: '10.00', adjusted: 2 }),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Reajustar tabela' }));
    const dialog = screen.getByRole('dialog', { name: 'Reajustar tabela Particular' });
    expect(within(dialog).getByRole('button', { name: 'Aplicar reajuste' })).toBeDisabled();
    await userEvent.type(within(dialog).getByLabelText('Percentual (%)'), '10');
    await userEvent.selectOptions(within(dialog).getByLabelText('Procedimentos'), 'Consulta');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Calcular prévia' }));
    expect(await sent(fake, 'POST', '/price-tables/t0/adjustments/preview')).toEqual({ percent: '10', group_id: 'g1' });

    const lines = within(await within(dialog).findByRole('list', { name: 'Prévia do reajuste' })).getAllByRole('listitem');
    expect(lines[0]).toHaveTextContent('Consulta inicialR$ 150,00→');
    expect(within(dialog).getByLabelText('Novo preço de Consulta inicial')).toHaveValue('165,00');
    await userEvent.clear(within(dialog).getByLabelText('Novo preço de Tratamento de canal, molar'));
    await userEvent.type(within(dialog).getByLabelText('Novo preço de Tratamento de canal, molar'), '1.200,00');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Aplicar reajuste a 2 procedimentos' }));

    expect(await sent(fake, 'POST', '/price-tables/t0/adjustments')).toEqual({
      percent: '10.00',
      items: [
        { procedure_id: 'p1', before_cents: 15000, after_cents: 16500 },
        { procedure_id: 'p2', before_cents: 110000, after_cents: 120000 },
      ],
    });
    expect(await screen.findByText('Reajuste aplicado a 2 procedimentos.')).toBeInTheDocument();
  });

  it('RN-CAT-007: an empty "after" is not sent; a price changed meanwhile asks for a new preview', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'POST /price-tables/t0/adjustments/preview': ok(PREVIEW),
      'POST /price-tables/t0/adjustments': () => problem(409, 'ADJUSTMENT_STALE', 'Algum preço mudou desde a prévia. Calcule a prévia de novo.'),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Reajustar tabela' }));
    const dialog = screen.getByRole('dialog', { name: 'Reajustar tabela Particular' });
    await userEvent.type(within(dialog).getByLabelText('Percentual (%)'), '10');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Calcular prévia' }));
    await userEvent.clear(await within(dialog).findByLabelText('Novo preço de Consulta inicial'));
    await userEvent.click(within(dialog).getByRole('button', { name: 'Aplicar reajuste a 2 procedimentos' }));
    expect(within(dialog).getByText('Valor inválido. Use, por exemplo, 220,00.')).toBeInTheDocument();
    expect(last(fake, 'POST', '/price-tables/t0/adjustments')).toBeUndefined();

    await userEvent.type(within(dialog).getByLabelText('Novo preço de Consulta inicial'), '165');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Aplicar reajuste a 2 procedimentos' }));
    expect(await within(dialog).findByText('Algum preço mudou desde a prévia. Calcule a prévia de novo.')).toBeInTheDocument();
  });

  it('RN-CAT-007: a percent out of range comes back on the field, and changing it drops the preview', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'POST /price-tables/t0/adjustments/preview': (request) =>
        request
          .clone()
          .json()
          .then((body: { percent: string }) =>
            body.percent === '150' ? problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'percent', code: 'ADJUSTMENT_PERCENT_INVALID', message: 'O percentual vai de −50 a 100.' }]) : Response.json({ data: PREVIEW }),
          ),
    });

    await userEvent.click(await screen.findByRole('button', { name: 'Reajustar tabela' }));
    const dialog = screen.getByRole('dialog', { name: 'Reajustar tabela Particular' });
    await userEvent.type(within(dialog).getByLabelText('Percentual (%)'), '150');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Calcular prévia' }));
    expect(await within(dialog).findByText('O percentual vai de −50 a 100.')).toBeInTheDocument();

    await userEvent.clear(within(dialog).getByLabelText('Percentual (%)'));
    await userEvent.type(within(dialog).getByLabelText('Percentual (%)'), '10');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Calcular prévia' }));
    expect(await within(dialog).findByRole('list', { name: 'Prévia do reajuste' })).toBeInTheDocument();
    await userEvent.type(within(dialog).getByLabelText('Percentual (%)'), '5');
    expect(within(dialog).queryByRole('list', { name: 'Prévia do reajuste' })).not.toBeInTheDocument();
    expect(fake.requests.filter((request) => request.method === 'POST')).toHaveLength(2);
  });
});

describe('RN-CAT-014: price tables', () => {
  it('RN-CAT-003: a new insurance table is created and chosen', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'POST /price-tables': () => Response.json({ data: { ...BEM_ESTAR, id: 't9', name: 'Convênio Vida Plena' } }, { status: 201 }) });

    await userEvent.click(await screen.findByRole('button', { name: '+ Nova tabela de convênio' }));
    const dialog = screen.getByRole('dialog', { name: 'Nova tabela de convênio' });
    await userEvent.type(within(dialog).getByLabelText('Nome do convênio'), 'Convênio Vida Plena');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Criar tabela' }));

    expect(await sent(fake, 'POST', '/price-tables')).toEqual({ name: 'Convênio Vida Plena' });
  });

  it('RN-CAT-014: the Particular table has no actions; an insurance table is renamed and inactivated with its version', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'PUT /price-tables/t1': ok(BEM_ESTAR) });

    await screen.findByRole('group', { name: 'Tabelas de preço' });
    expect(screen.queryByRole('button', { name: 'Excluir tabela' })).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /^Convênio Bem-Estar/ }));
    await userEvent.click(await screen.findByRole('button', { name: 'Inativar' }));
    expect(await sent(fake, 'PUT', '/price-tables/t1')).toEqual({ version: 4, name: 'Convênio Bem-Estar', active: false });

    await userEvent.click(screen.getByRole('button', { name: 'Renomear' }));
    const dialog = screen.getByRole('dialog', { name: 'Renomear a tabela Convênio Bem-Estar' });
    await userEvent.type(within(dialog).getByLabelText('Nome do convênio'), ' Plus');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Salvar' }));
    expect(await sent(fake, 'PUT', '/price-tables/t1')).toEqual({ version: 4, name: 'Convênio Bem-Estar Plus', active: true });
  });

  it('RN-CAT-014: a table used by patients is not removed: the answer says to inactivate it', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'DELETE /price-tables/t1': () => problem(422, 'PRICE_TABLE_IN_USE', 'Esta tabela é usada por pacientes. Inative-a em vez de excluir.'),
    });

    await userEvent.click(await screen.findByRole('button', { name: /^Convênio Bem-Estar/ }));
    await userEvent.click(await screen.findByRole('button', { name: 'Excluir tabela' }));
    const confirm = screen.getByRole('alertdialog', { name: 'Excluir a tabela Convênio Bem-Estar?' });
    await userEvent.click(within(confirm).getByRole('button', { name: 'Excluir tabela' }));

    expect(await within(confirm).findByText('Esta tabela é usada por pacientes. Inative-a em vez de excluir.')).toBeInTheDocument();
    expect(await sent(fake, 'DELETE', '/price-tables/t1')).toEqual({ version: 4 });
  });
});

describe('RN-CAT-001: procedure groups', () => {
  it('RN-CAT-001: lists the groups with their count; only an empty group can be removed', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, { 'DELETE /procedure-groups/g4': () => new Response(null, { status: 204 }) });

    await userEvent.click(await screen.findByRole('tab', { name: 'Grupos' }));
    const items = within(await screen.findByRole('list', { name: 'Grupos de procedimentos' })).getAllByRole('listitem');
    expect(items.map((item) => item.textContent)).toEqual(['COConsulta1 procedimentoRenomear', 'ENEndodontia1 procedimentoRenomear', 'RARadiologia1 procedimentoRenomear', 'LALaser0 procedimentosRenomearExcluir']);

    await userEvent.click(screen.getByRole('button', { name: 'Excluir Laser' }));
    await userEvent.click(within(screen.getByRole('alertdialog', { name: 'Excluir o grupo Laser?' })).getByRole('button', { name: 'Excluir grupo' }));
    expect(await sent(fake, 'DELETE', '/procedure-groups/g4')).toEqual({ version: 3 });
  });

  it('RN-CAT-001: a group is created and renamed; a repeated name comes back on the field', async () => {
    const fake = renderPage(['catalog.manage'], MARIA, {
      'POST /procedure-groups': () => problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'name', code: 'PROCEDURE_GROUP_DUPLICATED', message: 'Já existe um grupo com este nome.' }]),
      'PUT /procedure-groups/g2': ok(GROUPS[1]),
    });

    await userEvent.click(await screen.findByRole('tab', { name: 'Grupos' }));
    const form = await screen.findByRole('form', { name: 'Novo grupo' });
    await userEvent.type(within(form).getByLabelText('Nome'), 'consulta');
    await userEvent.click(within(form).getByRole('button', { name: 'Criar grupo' }));
    expect(await within(form).findByText('Já existe um grupo com este nome.')).toBeInTheDocument();
    expect(await sent(fake, 'POST', '/procedure-groups')).toEqual({ name: 'consulta' });

    await userEvent.click(screen.getByRole('button', { name: 'Renomear Endodontia' }));
    const field = screen.getByLabelText('Nome do grupo');
    await userEvent.clear(field);
    await userEvent.type(field, 'Endodontia e canal');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    expect(await sent(fake, 'PUT', '/procedure-groups/g2')).toEqual({ version: 2, name: 'Endodontia e canal' });
  });
});

describe('RN-CAT-020: reading without catalog.manage', () => {
  it('RN-CAT-020: everyone reads the tables, prices and groups; nothing changes without the key', async () => {
    renderPage([], JULIANA);

    expect((await row('Consulta inicial')).textContent).toBe('CON-01Consulta inicialTUSS —ConsultaR$ 150,00Ativo');
    expect(screen.queryByRole('button', { name: 'Reajustar tabela' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Novo procedimento' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: '+ Nova tabela de convênio' })).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('tab', { name: 'Grupos' }));
    expect(await screen.findByText('Endodontia')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Renomear/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('form', { name: 'Novo grupo' })).not.toBeInTheDocument();
  });

  it('D-086: Procedimentos e preços is a tab of Configurações', async () => {
    renderPage([], JULIANA);

    const nav = await screen.findByRole('navigation', { name: 'Configurações' });
    expect(within(nav).getByRole('link', { name: 'Procedimentos e preços' })).toHaveAttribute('aria-current', 'page');
  });
});

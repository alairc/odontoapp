import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { beforeEach, describe, expect, it } from 'vitest';
import { fillHome } from './home';
import { CLINIC, ESSENTIAL, fakeSite, problem, sitePlans } from './testing';

const page = (file: string) => new DOMParser().parseFromString(readFileSync(resolve(import.meta.dirname, '..', file), 'utf8'), 'text/html');

describe('RN-ASS-003: the home of the site', () => {
  let home: Document;

  beforeEach(() => {
    home = page('index.html');
  });

  const texts = (selector: string) => [...home.querySelectorAll(selector)].map((element) => element.textContent?.trim());

  it('RN-ASS-003: shows each plan with its price and limits, in the order of the API, and leads to the sign-up', async () => {
    await fillHome(home, fakeSite().api);

    expect(texts('[data-plans] [data-plan-name]')).toEqual(['Essencial', 'Clínica']);
    expect(texts('[data-plans] [data-plan-price]')).toEqual(['R$ 199,90', 'R$ 3.999,00']);
    expect(texts('[data-plans] [data-plan-period]')).toEqual(['por mês', 'por ano']);
    expect(texts('[data-plans] [data-plan-limit-text]')).toEqual([
      '1 dentista', '5 usuários no total', '20 GB para exames',
      '6 dentistas', 'Usuários sem limite', 'Espaço para exames sem limite',
    ]);
    expect([...home.querySelectorAll('[data-plans] a')].map((link) => link.getAttribute('href'))).toEqual([`/cadastro?plano=${ESSENTIAL}`, `/cadastro?plano=${CLINIC}`]);
    expect(home.querySelector('[data-plans-status]')).toHaveProperty('hidden', true);
  });

  it('RN-ASS-022: shows the support e-mail only when the platform has one', async () => {
    await fillHome(home, fakeSite({ 'GET /plans': () => Response.json(sitePlans({ support_email: null })) }).api);
    expect([...home.querySelectorAll('[data-support]')].every((box) => (box as HTMLElement).hidden)).toBe(true);

    await fillHome(home, fakeSite().api);
    expect([...home.querySelectorAll('[data-support]')].some((box) => (box as HTMLElement).hidden)).toBe(false);
    expect(home.querySelector('[data-support-link]')?.getAttribute('href')).toBe('mailto:suporte@odontoapp.example');
  });

  it('RN-ASS-003: says when there is no plan and when the plans did not load', async () => {
    await fillHome(home, fakeSite({ 'GET /plans': () => Response.json({ ...sitePlans(), data: [] }) }).api);
    expect(texts('[data-plans-status]')).toEqual(['Nenhum plano aberto para cadastro no momento.']);

    await fillHome(home, fakeSite({ 'GET /plans': () => problem(500, 'INTERNAL_ERROR', 'Erro') }).api);
    expect(texts('[data-plans-status]')).toEqual(['Não foi possível carregar os planos agora. Recarregue a página para tentar de novo.']);
  });

  it.each(['index.html', 'cadastro.html', 'cadastro/confirmar.html', 'termos.html', 'privacidade.html'])('ADR-0006: %s has nothing the strict CSP blocks', (file) => {
    const document = page(file);

    expect(document.querySelectorAll('[style], style, script:not([src])')).toHaveLength(0);
    expect([...document.querySelectorAll('*')].flatMap((element) => element.getAttributeNames()).filter((name) => name.startsWith('on'))).toEqual([]);
  });
});

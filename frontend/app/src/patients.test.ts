import { describe, expect, it } from 'vitest';
import { ageOn, birthLine, formatCep, formatCpf, formatDate, formatInstant, formatPhone, maskCpf, parseDate } from './patients';

describe('RN-PAC-004: patient formats', () => {
  it('RN-PAC-003: the CPF is shown with the mask, or masked as in lists', () => {
    expect(formatCpf('52998224725')).toBe('529.982.247-25');
    expect(maskCpf('52998224725')).toBe('***.982.247-**');
    expect(formatCpf('123')).toBe('123');
    expect(maskCpf(null)).toBe('');
  });

  it('RN-PAC-004: mobile and phone get DDD and the dash', () => {
    expect(formatPhone('11987654321')).toBe('(11) 98765-4321');
    expect(formatPhone('1134567890')).toBe('(11) 3456-7890');
    expect(formatPhone('999')).toBe('999');
    expect(formatPhone(null)).toBe('');
  });

  it('RN-PAC-005: the CEP gets the dash', () => {
    expect(formatCep('01310100')).toBe('01310-100');
    expect(formatCep(null)).toBe('');
  });

  it('RN-GER-003: dates are typed and shown as dd/mm/aaaa', () => {
    expect(formatDate('1990-04-02')).toBe('02/04/1990');
    expect(formatDate(null)).toBe('');
    expect(parseDate('02/04/1990')).toBe('1990-04-02');
    expect(parseDate('  ')).toBeNull();
    expect(parseDate('2/4/90')).toBe('2/4/90');
    expect(formatInstant('2026-12-19T13:00:00.000Z', 'America/Sao_Paulo')).toBe('19/12/2026');
    expect(formatInstant('2026-12-19T01:00:00.000Z', 'America/Sao_Paulo')).toBe('18/12/2026');
  });

  it('RN-PAC-006: the age turns on the birthday, and an impossible date has none', () => {
    const today = new Date(2026, 11, 18);
    expect(ageOn('2008-12-18', today)).toBe(18);
    expect(ageOn('2008-12-19', today)).toBe(17);
    expect(ageOn('2027-01-01', today)).toBe(-1);
    expect(ageOn('2010-02-30', today)).toBeNull();
    expect(birthLine(36, '1990-04-02')).toBe('36 anos · nasc. 02/04/1990');
    expect(birthLine(1, '2025-01-01')).toBe('1 ano · nasc. 01/01/2025');
    expect(birthLine(null, null)).toBe('Sem data de nascimento');
  });
});

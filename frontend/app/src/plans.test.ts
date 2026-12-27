import { describe, expect, it } from 'vitest';
import type { InstallmentTerms } from '@odontoapp/api-client';
import { addDays, daysBetween, discountCents, isTooth, parsePercent, parseTeeth, percentText, placeMark, placeText, redistribute } from './plans';

describe('RN-PLA-013: teeth, regions and faces', () => {
  it('RN-PLA-013: takes the FDI numbering, 11 to 48 permanent and 51 to 85 deciduous', () => {
    expect([11, 18, 21, 38, 48, 51, 55, 85].every(isTooth)).toBe(true);
    expect([10, 19, 49, 56, 86, 90, 9, 100].some(isTooth)).toBe(false);
  });

  it('RN-PLA-013: reads the teeth typed sorted and without repeats, and refuses any that is not a tooth', () => {
    expect(parseTeeth('27, 26 26;11')).toEqual([11, 26, 27]);
    expect(parseTeeth('')).toEqual([]);
    expect(parseTeeth('26, 19')).toBeNull();
    expect(parseTeeth('2a')).toBeNull();
    expect(parseTeeth('026')).toBeNull();
  });

  it('writes the place as the prototype does', () => {
    expect(placeText({ teeth: [26], region: null, faces: ['O'] })).toBe('Dente 26 · face O/I');
    expect(placeText({ teeth: [11, 21], region: null, faces: ['M', 'L'] })).toBe('Dentes 11, 21 · faces M, L/P');
    expect(placeText({ teeth: [], region: 'sextant_2', faces: [] })).toBe('2º sextante');
    expect(placeText({ teeth: [], region: null, faces: [] })).toBeNull();
    expect(placeMark({ teeth: [], region: 'whole_mouth' })).toBe('BT');
    expect(placeMark({ teeth: [], region: 'sextant_4' })).toBe('S4');
    expect(placeMark({ teeth: [], region: 'upper_arch' })).toBe('AS');
    expect(placeMark({ teeth: [], region: 'lower_arch' })).toBe('AI');
    expect(placeMark({ teeth: [11, 21], region: null })).toBe('2d');
    expect(placeMark({ teeth: [], region: null })).toBe('—');
  });
});

describe('RN-PLA-012: discount', () => {
  it('RN-PLA-012: an amount is taken as is; a percent is rounded to the cent with half a cent up', () => {
    expect(discountCents(128456, null)).toBe(0);
    expect(discountCents(128456, { kind: 'amount', value: 5000 })).toBe(5000);
    expect(discountCents(128456, { kind: 'percent', value: 1250 })).toBe(16057);
    expect(discountCents(10, { kind: 'percent', value: 5000 })).toBe(5);
    expect(discountCents(1, { kind: 'percent', value: 5000 })).toBe(1);
    expect(discountCents(1, { kind: 'percent', value: 4999 })).toBe(0);
  });

  it('reads and writes percents in hundredths', () => {
    expect(parsePercent('12,5')).toBe(1250);
    expect(parsePercent('12,25%')).toBe(1225);
    expect(parsePercent('100')).toBe(10000);
    expect(parsePercent('')).toBeNull();
    expect(parsePercent('100,01')).toBeUndefined();
    expect(parsePercent('12.5')).toBeUndefined();
    expect(percentText(1250)).toBe('12,5%');
    expect(percentText(1205)).toBe('12,05%');
    expect(percentText(1000)).toBe('10%');
  });
});

it('RN-PLA-022: counts the validity in days from the plan date', () => {
  expect(addDays('2026-10-28', 30)).toBe('2026-11-27');
  expect(addDays('2026-12-26', 365)).toBe('2027-12-26');
});

describe('RN-FIN-003: editing the installments before the approval', () => {
  const lines = (...amounts: number[]): InstallmentTerms[] => amounts.map((amount, index) => ({ number: index + 1, amount_cents: amount, due_date: '2026-12-09', payment_method: 'pix' }));
  const values = (result: InstallmentTerms[] | null) => result?.map((line) => line.amount_cents) ?? null;

  it('RN-FIN-003: spreads what is left over the following installments, the cents on the first of them; the earlier ones stay', () => {
    expect(values(redistribute(lines(41152, 41152, 41152), 0, 43456, 123456))).toEqual([43456, 40000, 40000]);
    expect(values(redistribute(lines(43456, 40000, 40000), 1, 30001, 123456))).toEqual([43456, 30001, 49999]);
    expect(values(redistribute(lines(25000, 25000, 25000, 25000), 0, 10000, 100000))).toEqual([10000, 30000, 30000, 30000]);
    expect(values(redistribute(lines(25000, 25000, 25000, 25000), 0, 9999, 100000))).toEqual([9999, 30001, 30000, 30000]);
    expect(values(redistribute(lines(50000, 50000), 0, 100000, 100000))).toEqual([100000, 0]);
  });

  it('RN-FIN-003: the last installment, or a value above what is left, cannot be spread', () => {
    expect(redistribute(lines(50000, 50000), 1, 40000, 100000)).toBeNull();
    expect(values(redistribute(lines(50000, 50000), 1, 50000, 100000))).toEqual([50000, 50000]);
    expect(redistribute(lines(50000, 50000), 0, 100001, 100000)).toBeNull();
  });

  it('RN-FIN-020: counts the days between two dates of the calendar', () => {
    expect(daysBetween('2026-12-01', '2026-12-09')).toBe(8);
    expect(daysBetween('2026-12-31', '2027-01-01')).toBe(1);
    expect(daysBetween('2026-10-24', '2026-11-03')).toBe(10);
  });
});

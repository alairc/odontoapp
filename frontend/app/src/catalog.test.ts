import { describe, expect, it } from 'vitest';
import { brl, folded, MAX_PRICE_CENTS, moneyInput, parseMoney } from './catalog';

describe('RN-CAT-015: prices on the screen', () => {
  it('RN-CAT-015: cents show as reais with the thousands dot', () => {
    expect(brl(0)).toBe('R$ 0,00');
    expect(brl(9)).toBe('R$ 0,09');
    expect(brl(22050)).toBe('R$ 220,50');
    expect(brl(123456789)).toBe('R$ 1.234.567,89');
    expect(brl(-1500)).toBe('−R$ 15,00');
    expect(moneyInput(110000)).toBe('1.100,00');
    expect(moneyInput(null)).toBe('');
  });

  it('RN-CAT-015: what is typed becomes cents; empty is no price and R$ 0,00 is a price', () => {
    expect(parseMoney('')).toBeNull();
    expect(parseMoney('  ')).toBeNull();
    expect(parseMoney('0')).toBe(0);
    expect(parseMoney('220')).toBe(22000);
    expect(parseMoney('220,5')).toBe(22050);
    expect(parseMoney('220,05')).toBe(22005);
    expect(parseMoney('1.234,56')).toBe(123456);
    expect(parseMoney('1234,56')).toBe(123456);
    expect(parseMoney('R$ 90,00')).toBe(9000);
  });

  it('RN-CAT-015: anything else is not a price', () => {
    expect(parseMoney('abc')).toBeUndefined();
    expect(parseMoney('-10')).toBeUndefined();
    expect(parseMoney('10,999')).toBeUndefined();
    expect(parseMoney('1.23,00')).toBeUndefined();
    expect(parseMoney('10.5')).toBeUndefined();
    expect(parseMoney(moneyInput(MAX_PRICE_CENTS))).toBe(MAX_PRICE_CENTS);
    expect(parseMoney(moneyInput(MAX_PRICE_CENTS + 1))).toBeUndefined();
  });

  it('RN-CAT-002: the search ignores case and accents', () => {
    expect(folded('Restauração em RESINA')).toBe('restauracao em resina');
  });
});

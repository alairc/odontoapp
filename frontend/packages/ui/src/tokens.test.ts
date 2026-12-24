import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { agendaAvatar, agendaColors, colors, contrast, effects, statusColors, type AgendaColor } from './tokens';

// Vitest hands CSS imports to its CSS pipeline, so `?raw` comes back empty: read the file itself.
const css = readFileSync(join(import.meta.dirname, 'styles.css'), 'utf8');

/*
 * D-026: the tokens of docs/design/identidade-visual.md, with the contrast the
 * document asks to check when they reach the code (WCAG AA: 4.5:1 for text).
 */
const AA_TEXT = 4.5;
const AA_NON_TEXT = 3;

describe('D-026: visual tokens', () => {
  it('D-026: styles.css declares exactly the colors of tokens.ts in the Tailwind @theme', () => {
    const declared = Object.fromEntries(
      [...css.matchAll(/--color-([a-z-]+):\s*(#[0-9A-Fa-f]{6});/g)].map(([, name, value]) => [name, value]),
    );

    expect(declared).toEqual(colors);
  });

  it.each([
    ['text on background', colors.text, colors.background],
    ['text on surface', colors.text, colors.surface],
    ['text-muted on surface', colors['text-muted'], colors.surface],
    ['text-muted on background', colors['text-muted'], colors.background],
    ['primary (link) on surface', colors.primary, colors.surface],
    ['primary (link) on background', colors.primary, colors.background],
    ['surface on primary (button)', colors.surface, colors.primary],
    ['surface on primary-strong (button hover)', colors.surface, colors['primary-strong']],
    ['primary-strong on primary-soft (active item)', colors['primary-strong'], colors['primary-soft']],
    ['danger on surface (field error)', colors.danger, colors.surface],
    ['surface on danger (destructive button)', colors.surface, colors.danger],
  ])('D-026: %s has WCAG AA text contrast', (_pair, foreground, background) => {
    expect(contrast(foreground, background)).toBeGreaterThanOrEqual(AA_TEXT);
  });

  it.each(Object.entries(statusColors))('RN-AGE-030: the %s label text has WCAG AA contrast on its background', (_status, tone) => {
    expect(contrast(tone.text, tone.bg)).toBeGreaterThanOrEqual(AA_TEXT);
  });

  it.each([
    ['surface on primary (lightest point of the gradient)', colors.surface, colors.primary],
    ['on-dark on primary', colors['on-dark'], colors.primary],
    ['on-dark on deep', colors['on-dark'], colors.deep],
    ['surface on deep-mid', colors.surface, colors['deep-mid']],
    ['accent on deep', colors.accent, colors.deep],
    ['deep on accent (badge)', colors.deep, colors.accent],
    ['text on table-head', colors.text, colors['table-head']],
    ['text-muted on table-head', colors['text-muted'], colors['table-head']],
  ])('D-050: %s has WCAG AA text contrast', (_pair, foreground, background) => {
    expect(contrast(foreground, background)).toBeGreaterThanOrEqual(AA_TEXT);
  });

  it.each([
    ['neutral tag', colors['neutral-strong'], colors['neutral-soft']],
    ['success tag and notice', colors['success-strong'], colors['success-soft']],
    ['warning tag', colors['warning-strong'], colors['warning-soft']],
    ['danger tag and error box', colors['danger-strong'], colors['danger-soft']],
    ['info notice', colors['primary-strong'], colors['primary-soft']],
  ])('D-050: %s text has WCAG AA contrast on its soft background', (_pair, foreground, background) => {
    expect(contrast(foreground, background)).toBeGreaterThanOrEqual(AA_TEXT);
  });

  it.each(Object.keys(agendaColors) as AgendaColor[])(
    'RN-IAM-016: agenda color %s is a filled avatar only when white initials pass AA, otherwise a ring',
    (color) => {
      const { kind, hex } = agendaAvatar(color);
      const whitePasses = contrast('#FFFFFF', hex) >= AA_TEXT;

      expect(kind).toBe(whitePasses ? 'fill' : 'ring');
      // The ring is a non-text mark: it must still stand out from the white card.
      expect(contrast(hex, colors.surface)).toBeGreaterThanOrEqual(kind === 'ring' ? 2 : AA_TEXT);
    },
  );

  it('RN-IAM-016: the six legacy options exist, and a light one (yellow) becomes a ring', () => {
    expect(Object.keys(agendaColors)).toEqual(['dark_green', 'gray', 'green', 'blue', 'yellow', 'red']);
    expect(agendaAvatar('yellow').kind).toBe('ring');
    expect(agendaAvatar('dark_green').kind).toBe('fill');
  });

  it('D-050: accent is only for icons and focus on the gradient, never text on light backgrounds', () => {
    expect(contrast(colors.accent, colors.primary)).toBeGreaterThanOrEqual(AA_NON_TEXT);
    expect(contrast(colors.accent, colors.surface)).toBeLessThan(AA_NON_TEXT);
  });

  it('D-050: styles.css declares the shadows and gradients of tokens.ts', () => {
    expect(css).toContain(`--shadow-soft: ${effects['shadow-soft']};`);
    expect(css).toContain(`--shadow-float: ${effects['shadow-float']};`);
    expect(css).toContain(`background-image: ${effects['gradient-dark']};`);
    expect(css).toContain(`background-image: ${effects['gradient-dark-alt']};`);
  });

  it('D-026: the focus outline (primary) is visible on surface and background', () => {
    expect(contrast(colors.primary, colors.surface)).toBeGreaterThanOrEqual(AA_NON_TEXT);
    expect(contrast(colors.primary, colors.background)).toBeGreaterThanOrEqual(AA_NON_TEXT);
  });

  it('D-026: contrast follows WCAG (black on white is 21:1, a color on itself is 1:1, order does not matter)', () => {
    expect(contrast('#000000', '#FFFFFF')).toBeCloseTo(21, 5);
    expect(contrast('#FFFFFF', '#000000')).toBeCloseTo(21, 5);
    expect(contrast(colors.primary, colors.primary)).toBe(1);
    expect(contrast('#767676', '#FFFFFF')).toBeCloseTo(4.54, 2);
  });
});

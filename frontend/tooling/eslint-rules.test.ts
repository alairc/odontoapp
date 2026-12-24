import { ESLint } from 'eslint';
import { describe, expect, it } from 'vitest';

/*
 * Self-test of the ESLint rules of ADR-0006 (Conformidade), like the detectors of
 * the backend architecture tests: each forbidden form is reported, and allowed
 * code is not.
 */
const eslint = new ESLint({ cwd: new URL('..', import.meta.url).pathname });

async function rulesFor(filePath: string, code: string): Promise<string[]> {
  const [result] = await eslint.lintText(code, { filePath });

  return (result?.messages ?? []).map((message) => message.ruleId ?? message.message);
}

describe('ADR-0006: lint rules of the front-end', () => {
  it.each([
    ['fetch("/api/v1/x");', 'no-restricted-globals'],
    ['window.fetch("/api/v1/x");', 'no-restricted-properties'],
    ['globalThis.fetch("/api/v1/x");', 'no-restricted-properties'],
  ])('ADR-0006: "%s" outside the api-client is refused', async (code, rule) => {
    expect(await rulesFor('app/src/feature.ts', code)).toEqual([rule]);
  });

  it.each([
    ['localStorage.setItem("token", "x");', 'no-restricted-globals'],
    ['sessionStorage.getItem("token");', 'no-restricted-globals'],
    ['window.localStorage.clear();', 'no-restricted-properties'],
    ['self.sessionStorage.clear();', 'no-restricted-properties'],
  ])('ADR-0006: "%s" is refused everywhere, the api-client included', async (code, rule) => {
    expect(await rulesFor('app/src/feature.ts', code)).toEqual([rule]);
    expect(await rulesFor('packages/api-client/src/client.ts', code)).toEqual([rule]);
  });

  it('ADR-0006: the api-client may call fetch', async () => {
    expect(await rulesFor('packages/api-client/src/client.ts', 'export const r = fetch("/api/v1/x");')).toEqual([]);
  });

  it('ADR-0006: hooks rules apply to components', async () => {
    const code = 'import { useState } from "react";\nexport function C({ on }: { on: boolean }) { if (on) { useState(0); } return null; }';

    expect(await rulesFor('app/src/C.tsx', code)).toEqual(['react-hooks/rules-of-hooks']);
  });
});

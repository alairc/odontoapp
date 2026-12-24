// ESLint for the whole workspace (ADR-0006, Conformidade). `npm run lint`, via `make front-test`.
import js from '@eslint/js';
import reactHooks from 'eslint-plugin-react-hooks';
import { defineConfig } from 'eslint/config';
import globals from 'globals';
import tseslint from 'typescript-eslint';

const FETCH = 'Chame a API só pelo @odontoapp/api-client (ADR-0006): nada de fetch direto.';
const STORAGE = 'Nada de dados no armazenamento do navegador (ADR-0006 §3): a sessão é o cookie HttpOnly.';

/** @param {boolean} allowFetch */
function browserRestrictions(allowFetch) {
  const globalsList = [
    { name: 'localStorage', message: STORAGE },
    { name: 'sessionStorage', message: STORAGE },
    ...(allowFetch ? [] : [{ name: 'fetch', message: FETCH }]),
  ];
  const owners = ['window', 'globalThis', 'self'];
  const properties = owners.flatMap((object) => [
    { object, property: 'localStorage', message: STORAGE },
    { object, property: 'sessionStorage', message: STORAGE },
    ...(allowFetch ? [] : [{ object, property: 'fetch', message: FETCH }]),
  ]);

  return {
    'no-restricted-globals': ['error', ...globalsList],
    'no-restricted-properties': ['error', ...properties],
  };
}

export default defineConfig(
  { ignores: ['**/dist/**', '**/node_modules/**', '**/test-results/**', '**/playwright-report/**'] },
  js.configs.recommended,
  tseslint.configs.recommended,
  reactHooks.configs.flat.recommended,
  {
    languageOptions: { globals: { ...globals.browser, ...globals.node } },
    rules: browserRestrictions(false),
  },
  {
    files: ['packages/api-client/src/**'],
    rules: browserRestrictions(true),
  },
);

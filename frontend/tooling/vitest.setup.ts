import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach, vi } from 'vitest';

// jsdom has no layout: the router's scroll restoration calls scrollTo.
vi.stubGlobal('scrollTo', () => undefined);

afterEach(() => {
  cleanup();
});

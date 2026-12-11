import { createRootRoute, createRoute, createRouter, type RouterHistory } from '@tanstack/react-router';
import { Layout } from './routes/Layout';
import { HomePage, LoginPage, NotFoundPage, SuspendedAccountPage } from './routes/pages';
import { LOGIN_PATH, SUSPENDED_PATH } from './session';

/** Typed routes in code (TanStack Router, ADR-0006 §4). */
const rootRoute = createRootRoute({ component: Layout, notFoundComponent: NotFoundPage });

const routeTree = rootRoute.addChildren([
  createRoute({ getParentRoute: () => rootRoute, path: '/', component: HomePage }),
  createRoute({ getParentRoute: () => rootRoute, path: LOGIN_PATH, component: LoginPage }),
  createRoute({ getParentRoute: () => rootRoute, path: SUSPENDED_PATH, component: SuspendedAccountPage }),
]);

export function createAppRouter(history?: RouterHistory) {
  return createRouter({ routeTree, ...(history ? { history } : {}) });
}

declare module '@tanstack/react-router' {
  interface Register {
    router: ReturnType<typeof createAppRouter>;
  }
}

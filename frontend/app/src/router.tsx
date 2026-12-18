import { createRootRoute, createRoute, createRouter, Outlet, redirect, type RouterHistory } from '@tanstack/react-router';
import { AppShell, SettingsLayout } from './routes/AppShell';
import { ClinicDataPage, CLINIC_DATA_PATH } from './routes/ClinicDataPage';
import { InvitationPage, INVITATION_PATH } from './routes/InvitationPage';
import { LoginPage } from './routes/LoginPage';
import { UserPermissionsPage, USER_PERMISSIONS_PATH } from './routes/UserPermissionsPage';
import { UsersPage } from './routes/UsersPage';
import { MyAccountPage, MY_ACCOUNT_PATH } from './routes/MyAccountPage';
import { NotFoundPage, SuspendedAccountPage } from './routes/pages';
import { RecoverPasswordPage, ResetPasswordPage, RESET_PASSWORD_PATH } from './routes/RecoverPasswordPage';
import { LOGIN_PATH, RECOVER_PASSWORD_PATH, SUSPENDED_PATH, type LoginSearch } from './session';

/** Typed routes in code (TanStack Router, ADR-0006 §4). */
const rootRoute = createRootRoute({ component: Outlet, notFoundComponent: NotFoundPage });

/* Public screens: no session needed. */
const loginRoute = createRoute({
  getParentRoute: () => rootRoute,
  path: LOGIN_PATH,
  validateSearch: (search: Record<string, unknown>): LoginSearch => (search.sessao === 'expirada' ? { sessao: 'expirada' } : {}),
  component: LoginPage,
});
const invitationRoute = createRoute({ getParentRoute: () => rootRoute, path: INVITATION_PATH, component: InvitationPage });
const recoverRoute = createRoute({ getParentRoute: () => rootRoute, path: RECOVER_PASSWORD_PATH, component: RecoverPasswordPage });
const resetRoute = createRoute({ getParentRoute: () => rootRoute, path: RESET_PASSWORD_PATH, component: ResetPasswordPage });
const suspendedRoute = createRoute({ getParentRoute: () => rootRoute, path: SUSPENDED_PATH, component: SuspendedAccountPage });

/* Signed-in application: the shell asks GET /me, and a 401 leads to the login. */
const appRoute = createRoute({ getParentRoute: () => rootRoute, id: 'app', component: AppShell });

const homeRoute = createRoute({
  getParentRoute: () => appRoute,
  path: '/',
  beforeLoad: () => {
    // Only Configurações exists in phase 2: it is the start page (T-119).
    throw redirect({ to: '/configuracoes/usuarios', replace: true });
  },
});

const myAccountRoute = createRoute({
  getParentRoute: () => appRoute,
  path: MY_ACCOUNT_PATH,
  component: MyAccountPage,
});

const settingsRoute = createRoute({ getParentRoute: () => appRoute, path: '/configuracoes', component: SettingsLayout });

const usersRoute = createRoute({
  getParentRoute: () => settingsRoute,
  path: '/usuarios',
  component: UsersPage,
});

const userPermissionsRoute = createRoute({
  getParentRoute: () => settingsRoute,
  path: USER_PERMISSIONS_PATH,
  component: UserPermissionsPage,
});

const clinicRoute = createRoute({
  getParentRoute: () => settingsRoute,
  path: CLINIC_DATA_PATH,
  component: ClinicDataPage,
});

const routeTree = rootRoute.addChildren([
  loginRoute,
  invitationRoute,
  recoverRoute,
  resetRoute,
  suspendedRoute,
  appRoute.addChildren([homeRoute, myAccountRoute, settingsRoute.addChildren([usersRoute, userPermissionsRoute, clinicRoute])]),
]);

export function createAppRouter(history?: RouterHistory) {
  return createRouter({ routeTree, ...(history ? { history } : {}) });
}

declare module '@tanstack/react-router' {
  interface Register {
    router: ReturnType<typeof createAppRouter>;
  }
}

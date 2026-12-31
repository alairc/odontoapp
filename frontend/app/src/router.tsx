import { createRootRoute, createRoute, createRouter, Outlet, redirect, type RouterHistory } from '@tanstack/react-router';
import { AGENDA_PATH, agendaLink } from './agenda';
import { DASHBOARD_PATH } from './dashboard';
import { AgendaPage } from './routes/AgendaPage';
import { AppShell, SettingsLayout } from './routes/AppShell';
import { ClinicDataPage, CLINIC_DATA_PATH } from './routes/ClinicDataPage';
import { DashboardPage } from './routes/DashboardPage';
import { HolidaysPage, HOLIDAYS_PATH } from './routes/HolidaysPage';
import { NoteTemplatesPage } from './routes/NoteTemplatesPage';
import { NOTE_TEMPLATES_PATH } from './clinical';
import { PROCEDURES_PATH } from './catalog';
import { ProceduresPage } from './routes/ProceduresPage';
import { WorkingHoursPage, WORKING_HOURS_PATH } from './routes/WorkingHoursPage';
import { InvitationPage, INVITATION_PATH } from './routes/InvitationPage';
import { ANAMNESIS_LINK_PATH, PatientAnamnesisPage } from './routes/PatientAnamnesisPage';
import { LoginPage } from './routes/LoginPage';
import { UserPermissionsPage, USER_PERMISSIONS_PATH } from './routes/UserPermissionsPage';
import { UsersPage } from './routes/UsersPage';
import { MyAccountPage, MY_ACCOUNT_PATH } from './routes/MyAccountPage';
import { NotFoundPage, SuspendedAccountPage } from './routes/pages';
import { EditPatientPage, NewPatientPage } from './routes/PatientFormPage';
import { PatientRecordPage, type PatientRecordSearch } from './routes/PatientRecordPage';
import { PlanPage } from './routes/PlanPage';
import { PlansPage } from './routes/PlansPage';
import { PLANS_PATH, plansSearch } from './planAccounts';
import { OVERDUE_REPORT_PATH, overdueSearch, REPORTS_PATH, reportsSearch } from './reports';
import { OverdueReportPage } from './routes/OverdueReportPage';
import { ReportsPage } from './routes/ReportsPage';
import { PLAN_PATH } from './plans';
import { PatientsPage } from './routes/PatientsPage';
import { EDIT_PATIENT_PATH, NEW_PATIENT_PATH, PATIENT_PATH, PATIENTS_PATH } from './patients';
import { RecoverPasswordPage, ResetPasswordPage, RESET_PASSWORD_PATH } from './routes/RecoverPasswordPage';
import { DelinquentAccountPage } from './routes/DelinquentAccountPage';
import { SubscriptionPage, SUBSCRIPTION_CHILD_PATH } from './routes/SubscriptionPage';
import { DELINQUENT_PATH, LOGIN_PATH, RECOVER_PASSWORD_PATH, SUSPENDED_PATH, type LoginSearch } from './session';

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
const anamnesisLinkRoute = createRoute({ getParentRoute: () => rootRoute, path: ANAMNESIS_LINK_PATH, component: PatientAnamnesisPage });
const recoverRoute = createRoute({ getParentRoute: () => rootRoute, path: RECOVER_PASSWORD_PATH, component: RecoverPasswordPage });
const resetRoute = createRoute({ getParentRoute: () => rootRoute, path: RESET_PASSWORD_PATH, component: ResetPasswordPage });
const suspendedRoute = createRoute({ getParentRoute: () => rootRoute, path: SUSPENDED_PATH, component: SuspendedAccountPage });

/* Signed in, but outside the shell: nothing else of the application answers (RN-ASS-062). */
const delinquentRoute = createRoute({ getParentRoute: () => rootRoute, path: DELINQUENT_PATH, component: DelinquentAccountPage });

/* Signed-in application: the shell asks GET /me, and a 401 leads to the login. */
const appRoute = createRoute({ getParentRoute: () => rootRoute, id: 'app', component: AppShell });

const homeRoute = createRoute({
  getParentRoute: () => appRoute,
  path: '/',
  beforeLoad: () => {
    // The agenda is the start page since it exists (T-189; before, Configurações, T-119).
    throw redirect({ to: AGENDA_PATH, replace: true });
  },
});

const myAccountRoute = createRoute({
  getParentRoute: () => appRoute,
  path: MY_ACCOUNT_PATH,
  component: MyAccountPage,
});

/* Agenda (PRD-003). */
const agendaRoute = createRoute({ getParentRoute: () => appRoute, path: AGENDA_PATH, validateSearch: agendaLink, component: AgendaPage });

/* Dashboard and reports (PRD-007). */
const dashboardRoute = createRoute({ getParentRoute: () => appRoute, path: DASHBOARD_PATH, component: DashboardPage });
const reportsRoute = createRoute({ getParentRoute: () => appRoute, path: REPORTS_PATH, validateSearch: reportsSearch, component: ReportsPage });
const overdueReportRoute = createRoute({ getParentRoute: () => appRoute, path: OVERDUE_REPORT_PATH, validateSearch: overdueSearch, component: OverdueReportPage });

/* Patients (PRD-002). */
const patientsRoute = createRoute({ getParentRoute: () => appRoute, path: PATIENTS_PATH, component: PatientsPage });
const newPatientRoute = createRoute({ getParentRoute: () => appRoute, path: NEW_PATIENT_PATH, component: NewPatientPage });
const patientRoute = createRoute({
  getParentRoute: () => appRoute,
  path: PATIENT_PATH,
  validateSearch: (search: Record<string, unknown>): PatientRecordSearch => (search.aba === 'planos' ? { aba: 'planos' } : {}),
  component: PatientRecordPage,
});
const editPatientRoute = createRoute({ getParentRoute: () => appRoute, path: EDIT_PATIENT_PATH, component: EditPatientPage });

/* Treatment plans (PRD-006). */
const planRoute = createRoute({ getParentRoute: () => appRoute, path: PLAN_PATH, component: PlanPage });
const plansRoute = createRoute({ getParentRoute: () => appRoute, path: PLANS_PATH, validateSearch: plansSearch, component: PlansPage });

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

const workingHoursRoute = createRoute({ getParentRoute: () => settingsRoute, path: WORKING_HOURS_PATH, component: WorkingHoursPage });
const holidaysRoute = createRoute({ getParentRoute: () => settingsRoute, path: HOLIDAYS_PATH, component: HolidaysPage });
const proceduresRoute = createRoute({ getParentRoute: () => settingsRoute, path: PROCEDURES_PATH, component: ProceduresPage });
const noteTemplatesRoute = createRoute({ getParentRoute: () => settingsRoute, path: NOTE_TEMPLATES_PATH, component: NoteTemplatesPage });
const subscriptionRoute = createRoute({ getParentRoute: () => settingsRoute, path: SUBSCRIPTION_CHILD_PATH, component: SubscriptionPage });

const routeTree = rootRoute.addChildren([
  loginRoute,
  invitationRoute,
  anamnesisLinkRoute,
  recoverRoute,
  resetRoute,
  suspendedRoute,
  delinquentRoute,
  appRoute.addChildren([homeRoute, myAccountRoute, agendaRoute, dashboardRoute, patientsRoute, newPatientRoute, patientRoute, editPatientRoute, planRoute, plansRoute, reportsRoute, overdueReportRoute, settingsRoute.addChildren([usersRoute, userPermissionsRoute, proceduresRoute, workingHoursRoute, holidaysRoute, noteTemplatesRoute, clinicRoute, subscriptionRoute])]),
]);

export function createAppRouter(history?: RouterHistory) {
  return createRouter({ routeTree, ...(history ? { history } : {}) });
}

declare module '@tanstack/react-router' {
  interface Register {
    router: ReturnType<typeof createAppRouter>;
  }
}

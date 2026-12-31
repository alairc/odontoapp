import { Link, Navigate, Outlet, useRouterState } from '@tanstack/react-router';
import { useEffect, useId, useRef, useState } from 'react';
import { initials, roleLabel, useCurrentUser, useLogout } from '../currentUser';
import { formatDate, useMyPermissions } from '../patients';
import { PLANS_VIEW } from '../plans';
import { REPORTS_FINANCIAL, REPORTS_VIEW } from '../reports';
import { DELINQUENT_PATH } from '../session';
import { daysText, SUBSCRIPTION_PATH, TRIAL_DAYS, useSubscriptionStatus } from '../subscription';
import { Brand, Icon } from './brand';
import { GlobalSearch, useSearchShortcut } from './GlobalSearch';


/**
 * Items of the sidebar. An item with `permissions` shows only for whoever has
 * one of the keys (RN-PLA-005); `professional` opens it to any professional,
 * who always has their own numbers (RN-REL-003). The server still decides.
 */
export const NAV_ITEMS: readonly { label: string; to: '/agenda' | '/painel' | '/pacientes' | '/planos' | '/relatorios' | '/configuracoes/usuarios'; section: string; icon: string; permissions?: readonly string[]; professional?: true }[] = [
  {
    label: 'Agenda',
    to: '/agenda',
    section: '/agenda',
    icon: 'M4 5h16v16H4zM4 9h16M8 3v4M16 3v4',
  },
  {
    label: 'Painel',
    to: '/painel',
    section: '/painel',
    icon: 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
  },
  {
    label: 'Pacientes',
    to: '/pacientes',
    section: '/pacientes',
    icon: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21c0-3.9 3.1-7 7-7s7 3.1 7 7M17 11a3 3 0 1 0 0-6M22 21c0-3-1.8-5.4-4.5-6.4',
  },
  {
    label: 'Planos',
    to: '/planos',
    section: '/planos',
    icon: 'M6 3h9l4 4v14H6zM9 12h7M9 16h7M9 8h3',
    permissions: [PLANS_VIEW],
  },
  {
    label: 'Relatórios',
    to: '/relatorios',
    section: '/relatorios',
    icon: 'M4 20V10M10 20V4M16 20v-7M2 20h20',
    permissions: [REPORTS_VIEW, REPORTS_FINANCIAL],
    professional: true,
  },
  {
    label: 'Configurações',
    to: '/configuracoes/usuarios',
    section: '/configuracoes',
    icon: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M14 4v4M8 10v4M16 16v4',
  },
];

/** The days left of the trial, for the titular (RN-ASS-042, Layout prototype). */
function TrialCard({ daysLeft, onClose }: { daysLeft: number; onClose: () => void }) {
  return (
    <Link to={SUBSCRIPTION_PATH} onClick={onClose} className="mt-auto flex flex-col gap-1.5 rounded-[14px] bg-surface p-4 no-underline shadow-float">
      <span className="text-[13px] font-semibold text-primary-strong">Período de teste</span>
      <span className="text-xs leading-snug text-neutral-strong">{daysLeft === 0 ? 'Hoje é o último dia grátis.' : `${daysLeft === 1 ? 'Falta' : 'Faltam'} ${daysText(daysLeft)} grátis.`}</span>
      <span aria-hidden="true" className="mt-1 h-1.5 overflow-hidden rounded-full bg-primary-soft">
        <span className="block h-full rounded-full bg-primary" style={{ width: `${Math.max(0, Math.round((1 - daysLeft / TRIAL_DAYS) * 100))}%` }} />
      </span>
    </Link>
  );
}

/** The grace, on top of every screen, for whoever sees the invoices (RN-ASS-060); only the titular has the screen of the subscription. */
function GraceBanner({ dueOn, regularizeBy, titular }: { dueOn: string; regularizeBy: string; titular: boolean }) {
  return (
    <div role="note" aria-label="Fatura vencida" className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-[#F3D9C4] bg-warning-soft px-4 py-2.5 text-sm text-warning-strong wide:px-6">
      <span>
        Fatura vencida em <b>{formatDate(dueOn)}</b>; regularize até <b>{formatDate(regularizeBy)}</b> para evitar o bloqueio.
      </span>
      {titular ? (
        <Link to={SUBSCRIPTION_PATH} className="font-semibold text-warning-strong underline">
          Ver fatura
        </Link>
      ) : null}
    </div>
  );
}

/** Sidebar on the gradient; up to 800 px it is a drawer opened from the top bar. */
const SEARCH_ICON = 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4';

function Sidebar({ id, open, onClose, onSearch }: { id: string; open: boolean; onClose: () => void; onSearch: () => void }) {
  const pathname = useRouterState({ select: (state) => state.location.pathname });
  const keys = useMyPermissions().data ?? [];
  const professional = useCurrentUser().data?.user.kind === 'professional';
  const trial = useSubscriptionStatus().data?.trial;

  return (
    <nav
      id={id}
      aria-label="Menu principal"
      className={`on-dark bg-gradient-dark fixed inset-y-0 left-0 z-50 flex w-[280px] max-w-[86vw] flex-col gap-6 overflow-y-auto px-3.5 py-6 text-surface transition-transform duration-200 motion-reduce:transition-none wide:static wide:z-auto wide:w-[232px] wide:max-w-none wide:translate-x-0 wide:shadow-none ${
        open ? 'translate-x-0 shadow-float' : 'invisible -translate-x-[105%] wide:visible'
      }`}
    >
      <div className="flex items-center gap-2 px-2.5">
        <Brand size="md" />
        <button
          type="button"
          onClick={onClose}
          aria-label="Fechar menu"
          className="ml-auto flex size-11 items-center justify-center rounded-[10px] bg-white/12 wide:hidden"
        >
          <Icon path="M6 6l12 12M18 6 6 18" size={20} />
        </button>
      </div>
      <button
        type="button"
        onClick={() => {
          onClose();
          onSearch();
        }}
        aria-keyshortcuts="Control+K Meta+K"
        className="flex min-h-11 items-center gap-2 whitespace-nowrap rounded-[10px] border border-white/24 bg-white/8 pl-3 pr-2.5 text-left text-sm text-surface hover:bg-white/16 wide:min-h-10"
      >
        <Icon path={SEARCH_ICON} />
        Buscar paciente
        <kbd aria-hidden="true" className="ml-auto rounded-[6px] border border-white/30 px-1 py-0.5 font-sans text-[11px] font-semibold text-on-dark">
          Ctrl K
        </kbd>
      </button>
      <ul className="m-0 flex list-none flex-col gap-0.5 p-0">
        {NAV_ITEMS.filter((item) => item.permissions === undefined || item.permissions.some((key) => keys.includes(key)) || (item.professional === true && professional)).map((item) => {
          const current = pathname.startsWith(item.section);

          return (
            <li key={item.to}>
              <Link
                to={item.to}
                onClick={onClose}
                aria-current={current ? 'page' : undefined}
                className={`flex min-h-11 items-center gap-2.5 rounded-control px-2.5 text-sm no-underline wide:min-h-10 ${
                  current
                    ? 'bg-white/14 font-semibold text-surface shadow-[inset_3px_0_0_var(--color-accent)] [&_svg]:text-accent'
                    : 'text-on-dark hover:bg-white/8 hover:text-surface'
                }`}
              >
                <Icon path={item.icon} />
                {item.label}
              </Link>
            </li>
          );
        })}
      </ul>
      {trial ? <TrialCard daysLeft={trial.days_left} onClose={onClose} /> : null}
    </nav>
  );
}

/** "Minha conta" and "Sair" under the user's name. Esc or a click outside closes it. */
function UserMenu({ name, role }: { name: string; role: string }) {
  const [open, setOpen] = useState(false);
  const menuId = useId();
  const wrapper = useRef<HTMLDivElement>(null);
  const trigger = useRef<HTMLButtonElement>(null);
  const logout = useLogout();

  useEffect(() => {
    if (!open) return;
    wrapper.current?.querySelector<HTMLElement>('[role="menuitem"]')?.focus();

    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
        trigger.current?.focus();
      }
    };
    const onPointer = (event: PointerEvent) => {
      if (!wrapper.current?.contains(event.target as Node)) setOpen(false);
    };
    document.addEventListener('keydown', onKey);
    document.addEventListener('pointerdown', onPointer);

    return () => {
      document.removeEventListener('keydown', onKey);
      document.removeEventListener('pointerdown', onPointer);
    };
  }, [open]);

  const item = 'block w-full rounded-control px-3 py-2.5 text-left text-sm no-underline hover:bg-background';

  return (
    <div ref={wrapper} className="relative ml-auto">
      <button
        ref={trigger}
        type="button"
        onClick={() => setOpen(!open)}
        aria-haspopup="menu"
        aria-expanded={open}
        aria-controls={open ? menuId : undefined}
        className="flex min-h-11 items-center gap-2.5 rounded-control px-2 py-1 text-left hover:bg-background"
      >
        <span aria-hidden="true" className="flex size-[34px] items-center justify-center rounded-full bg-primary text-[13px] font-semibold text-surface">
          {initials(name)}
        </span>
        <span className="flex flex-col">
          <span className="text-sm font-semibold text-text">{name}</span>
          <span className="text-xs text-text-muted">{role}</span>
        </span>
        <Icon path="m6 9 6 6 6-6" size={16} />
      </button>
      {open ? (
        <div id={menuId} role="menu" aria-label="Menu do usuário" className="absolute right-0 top-[calc(100%+6px)] z-40 flex w-[220px] flex-col rounded-[14px] border border-border bg-surface p-1.5 shadow-float">
          <Link to="/minha-conta" role="menuitem" onClick={() => setOpen(false)} className={`${item} text-text`}>
            Minha conta
          </Link>
          <div className="my-1 h-px bg-border" />
          <button type="button" role="menuitem" disabled={logout.isPending} onClick={() => logout.mutate()} className={`${item} text-danger`}>
            Sair
          </button>
        </div>
      ) : null}
    </div>
  );
}

/** Shell of the signed-in application (D-050, Layout prototype). */
export function AppShell() {
  const me = useCurrentUser();
  const status = useSubscriptionStatus();
  const [drawer, setDrawer] = useState(false);
  const [searching, setSearching] = useState(false);
  const navId = useId();
  const close = () => setDrawer(false);
  useSearchShortcut(() => setSearching(true));

  if (!me.data) {
    return (
      <div role="status" className="p-8 text-text-muted">
        Carregando…
      </div>
    );
  }

  // Also a screen that asks nothing of the business (RN-ASS-062).
  if (status.data?.status === 'delinquent') {
    return <Navigate to={DELINQUENT_PATH} replace />;
  }

  const { user } = me.data;
  const overdue = status.data?.overdue;

  return (
    <div className="min-h-screen wide:flex">
      <div className="on-dark bg-gradient-dark-alt sticky top-0 z-40 flex items-center gap-3 px-4 py-2.5 text-surface wide:hidden">
        <button
          type="button"
          onClick={() => setDrawer(!drawer)}
          aria-label="Abrir menu"
          aria-expanded={drawer}
          aria-controls={navId}
          className="flex size-11 items-center justify-center rounded-[10px] bg-white/12"
        >
          <Icon path="M4 7h16M4 12h16M4 17h16" size={22} />
        </button>
        <Brand size="sm" />
        <button
          type="button"
          onClick={() => setSearching(true)}
          aria-label="Buscar paciente"
          className="ml-auto flex size-11 items-center justify-center rounded-[10px] bg-white/12"
        >
          <Icon path={SEARCH_ICON} size={20} />
        </button>
      </div>
      {drawer ? <button type="button" aria-label="Fechar menu" onClick={close} className="fixed inset-0 z-45 bg-[rgba(2,24,29,.55)] wide:hidden" /> : null}
      <Sidebar id={navId} open={drawer} onClose={close} onSearch={() => setSearching(true)} />
      {searching ? <GlobalSearch onClose={() => setSearching(false)} /> : null}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex min-h-16 flex-wrap items-center gap-4 border-b border-border bg-surface px-4 py-3 wide:px-6">
          <span className="text-[15px] font-semibold">{user.clinic.name}</span>
          <UserMenu name={user.name} role={roleLabel(user)} />
        </header>
        {overdue ? <GraceBanner dueOn={overdue.due_on} regularizeBy={overdue.regularize_by} titular={user.titular} /> : null}
        <main className="flex w-full min-w-0 flex-col gap-5 px-4 py-5 wide:px-8 wide:py-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}

/** Tabs of Configurações. `titular` is a screen only the titular opens (RN-ASS-072). */
export const SETTINGS_TABS: readonly { label: string; to: string; titular?: true }[] = [
  { label: 'Usuários', to: '/configuracoes/usuarios' },
  { label: 'Procedimentos e preços', to: '/configuracoes/procedimentos' },
  { label: 'Horários da agenda', to: '/configuracoes/horarios' },
  { label: 'Feriados', to: '/configuracoes/feriados' },
  { label: 'Modelos do prontuário', to: '/configuracoes/modelos-prontuario' },
  { label: 'Dados da clínica', to: '/configuracoes/clinica' },
  { label: 'Assinatura', to: SUBSCRIPTION_PATH, titular: true },
];

export function SettingsLayout() {
  const titular = useCurrentUser().data?.user.titular === true;

  return (
    <>
      <nav aria-label="Configurações" className="flex gap-1.5 overflow-x-auto rounded-[14px] border border-border bg-surface p-1.5 shadow-soft">
        {SETTINGS_TABS.filter((tab) => tab.titular !== true || titular).map((tab) => (
          <Link
            key={tab.to}
            to={tab.to}
            activeProps={{ 'aria-current': 'page', className: 'bg-primary font-semibold text-surface' }}
            inactiveProps={{ className: 'font-medium text-neutral-strong hover:bg-background' }}
            className="flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-[10px] px-3.5 text-sm no-underline wide:min-h-10"
          >
            {tab.label}
          </Link>
        ))}
      </nav>
      <Outlet />
    </>
  );
}

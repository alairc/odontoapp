import { Link, Outlet, useRouterState } from '@tanstack/react-router';
import { useEffect, useId, useRef, useState } from 'react';
import { initials, roleLabel, useCurrentUser, useLogout } from '../currentUser';

const TOOTH = 'M7 3c-2.2 0-4 1.8-4 4.4 0 2.4.9 3.6 1.6 5.6.8 2.4.9 8 2.9 8 1.7 0 1.6-4.5 3-6.5.4-.6 1-.6 1.4 0 1.4 2 1.3 6.5 3 6.5 2 0 2.1-5.6 2.9-8 .7-2 1.6-3.2 1.6-5.6C21 4.8 19.2 3 17 3c-2 0-3 1.2-5 1.2S9 3 7 3z';

/**
 * Items of the sidebar. Only what exists in this phase: the other modules
 * (Painel, Agenda, Pacientes, Planos, Relatórios) enter with their screens.
 */
export const NAV_ITEMS = [
  {
    label: 'Configurações',
    to: '/configuracoes/usuarios',
    section: '/configuracoes',
    icon: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M14 4v4M8 10v4M16 16v4',
  },
] as const;

function Icon({ path, size = 18 }: { path: string; size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={path} />
    </svg>
  );
}

function Brand({ size }: { size: 'sm' | 'md' }) {
  const box = size === 'md' ? 'size-[34px] rounded-[10px]' : 'size-8 rounded-[9px]';

  return (
    <span className="flex items-center gap-2">
      <span className={`flex shrink-0 items-center justify-center bg-surface text-primary ${box}`}>
        <Icon path={TOOTH} size={size === 'md' ? 20 : 18} />
      </span>
      <span className={`font-bold text-surface ${size === 'md' ? 'text-[19px]' : 'text-lg'}`}>OdontoApp</span>
    </span>
  );
}

/** Sidebar on the gradient; up to 800 px it is a drawer opened from the top bar. */
function Sidebar({ id, open, onClose }: { id: string; open: boolean; onClose: () => void }) {
  const pathname = useRouterState({ select: (state) => state.location.pathname });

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
      <ul className="m-0 flex list-none flex-col gap-0.5 p-0">
        {NAV_ITEMS.map((item) => {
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
  const [drawer, setDrawer] = useState(false);
  const navId = useId();
  const close = () => setDrawer(false);

  if (!me.data) {
    return (
      <div role="status" className="p-8 text-text-muted">
        Carregando…
      </div>
    );
  }

  const { user } = me.data;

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
      </div>
      {drawer ? <button type="button" aria-label="Fechar menu" onClick={close} className="fixed inset-0 z-45 bg-[rgba(2,24,29,.55)] wide:hidden" /> : null}
      <Sidebar id={navId} open={drawer} onClose={close} />
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex min-h-16 flex-wrap items-center gap-4 border-b border-border bg-surface px-4 py-3 wide:px-6">
          <span className="text-[15px] font-semibold">{user.clinic.name}</span>
          <UserMenu name={user.name} role={roleLabel(user)} />
        </header>
        <main className="flex w-full max-w-[1240px] flex-col gap-5 px-4 py-5 wide:px-8 wide:py-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}

/** Tabs of Configurações: only the screens of this phase. */
export const SETTINGS_TABS = [
  { label: 'Usuários', to: '/configuracoes/usuarios' },
  { label: 'Dados da clínica', to: '/configuracoes/clinica' },
] as const;

export function SettingsLayout() {
  return (
    <>
      <nav aria-label="Configurações" className="flex gap-1.5 overflow-x-auto rounded-[14px] border border-border bg-surface p-1.5 shadow-soft">
        {SETTINGS_TABS.map((tab) => (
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

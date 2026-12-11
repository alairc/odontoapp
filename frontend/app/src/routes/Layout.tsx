import { Link, Outlet } from '@tanstack/react-router';

/** Shell of the application: brand as text until there is a logo (D-026, "ainda em aberto"). */
export function Layout() {
  return (
    <div className="min-h-screen">
      <header className="border-b border-border bg-surface">
        <div className="mx-auto flex h-14 max-w-6xl items-center px-6">
          <Link to="/" className="text-lg font-semibold text-primary">
            OdontoApp
          </Link>
        </div>
      </header>
      <main className="mx-auto max-w-6xl px-6 py-8">
        <Outlet />
      </main>
    </div>
  );
}

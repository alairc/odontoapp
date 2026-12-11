import { Link } from '@tanstack/react-router';
import type { ReactNode } from 'react';

/*
 * Placeholders of phase 1: no business screen yet. Login comes with IdentityAccess
 * (phase 2), the suspended account screen with Subscriptions (RN-ASS-062).
 */
function Page({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="rounded-card border border-border bg-surface p-8">
      <h1 className="mb-3 text-[28px] font-bold">{title}</h1>
      <div className="text-text-muted">{children}</div>
    </section>
  );
}

export function HomePage() {
  return (
    <Page title="OdontoApp">
      <p>Aplicação em construção.</p>
    </Page>
  );
}

export function LoginPage() {
  return (
    <Page title="Entrar">
      <p>Sua sessão terminou ou você ainda não entrou. O acesso chega na próxima fase.</p>
    </Page>
  );
}

export function SuspendedAccountPage() {
  return (
    <Page title="Conta suspensa">
      <p>O acesso da clínica está suspenso por pendência de pagamento.</p>
    </Page>
  );
}

export function NotFoundPage() {
  return (
    <Page title="Página não encontrada">
      <p className="mb-4">O endereço não existe ou você não tem acesso a ele.</p>
      <Link to="/" className="font-medium text-primary underline">
        Voltar ao início
      </Link>
    </Page>
  );
}

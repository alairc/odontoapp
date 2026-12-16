import { Card } from '@odontoapp/ui';
import { Link } from '@tanstack/react-router';
import type { ReactNode } from 'react';

/*
 * Public placeholders: the login screen comes in step 3 of delivery 6, the
 * suspended account screen with Subscriptions (RN-ASS-062).
 */
function PublicPage({ title, children }: { title: string; children: ReactNode }) {
  return (
    <main className="mx-auto max-w-xl px-6 py-12">
      <Card className="p-8">
        <h1 className="mb-3 text-[28px] font-bold">{title}</h1>
        <div className="text-text-muted">{children}</div>
      </Card>
    </main>
  );
}

export function LoginPage() {
  return (
    <PublicPage title="Entrar">
      <p>Sua sessão terminou ou você ainda não entrou.</p>
    </PublicPage>
  );
}

export function SuspendedAccountPage() {
  return (
    <PublicPage title="Conta suspensa">
      <p>O acesso da clínica está suspenso por pendência de pagamento.</p>
    </PublicPage>
  );
}

export function NotFoundPage() {
  return (
    <PublicPage title="Página não encontrada">
      <p className="mb-4">O endereço não existe ou você não tem acesso a ele.</p>
      <Link to="/" className="font-medium text-primary underline">
        Voltar ao início
      </Link>
    </PublicPage>
  );
}

/** Screen of delivery 6 still being built, inside the application shell. */
export function PendingPage({ title }: { title: string }) {
  return (
    <>
      <h1 className="m-0 text-[30px] font-bold leading-tight">{title}</h1>
      <Card className="p-6 text-text-muted">Tela em construção.</Card>
    </>
  );
}

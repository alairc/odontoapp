import { Link } from '@tanstack/react-router';
import type { ReactNode } from 'react';
import { PublicCard, PublicShell, PublicTitle } from './PublicShell';

/**
 * Column with a comfortable reading width for forms (U-1): the screens of the
 * application use the whole width of the browser, and forms stop at 960 px,
 * aligned with the title.
 */
export function ReadingColumn({ children }: { children: ReactNode }) {
  return <div className="flex w-full max-w-[960px] flex-col gap-5">{children}</div>;
}

/** Public screen with a title and text, on the gradient (D-050). */
function PublicPage({ title, children }: { title: string; children: ReactNode }) {
  return (
    <PublicShell>
      <PublicCard>
        <PublicTitle>{title}</PublicTitle>
        <div className="text-sm leading-normal text-text-muted">{children}</div>
      </PublicCard>
    </PublicShell>
  );
}

/** The account was suspended by the backoffice (RN-BKO-023); the session is over. */
export function SuspendedAccountPage() {
  return (
    <PublicPage title="Conta suspensa">
      <p className="m-0 mb-4">O acesso da clínica está suspenso e nenhum dado foi apagado. Fale com o suporte do OdontoApp.</p>
      <Link to="/entrar" className="font-medium text-primary underline">
        Voltar ao login
      </Link>
    </PublicPage>
  );
}

export function NotFoundPage() {
  return (
    <PublicPage title="Página não encontrada">
      <p className="m-0 mb-4">O endereço não existe ou você não tem acesso a ele.</p>
      <Link to="/" className="font-medium text-primary underline">
        Voltar ao início
      </Link>
    </PublicPage>
  );
}

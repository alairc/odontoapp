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

export function SuspendedAccountPage() {
  return (
    <PublicPage title="Conta suspensa">
      <p className="m-0">O acesso da clínica está suspenso por pendência de pagamento.</p>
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

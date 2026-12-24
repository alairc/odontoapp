import type { ReactNode } from 'react';
import { Brand } from './brand';

/** Rings of the public screens' background (decoration only). */
export function Rings() {
  return (
    <svg aria-hidden="true" width="900" height="900" viewBox="0 0 900 900" className="pointer-events-none absolute -bottom-[380px] -left-[320px] opacity-[.12]">
      {[440, 330, 220].map((radius) => (
        <circle key={radius} cx="450" cy="450" r={radius} fill="none" stroke="#7FD9CB" strokeWidth="2" />
      ))}
    </svg>
  );
}

/** White panel of the public screens, floating on the gradient (D-050). */
export function PublicCard({ children, className = '' }: { children: ReactNode; className?: string }) {
  return (
    <section className={`relative flex w-full max-w-[440px] flex-col gap-4 rounded-[20px] bg-surface p-6 text-text shadow-float wide:p-9 ${className}`.trim()}>
      {children}
    </section>
  );
}

export function PublicTitle({ children, lead }: { children: ReactNode; lead?: ReactNode }) {
  return (
    <div className="flex flex-col gap-1.5">
      <h1 className="m-0 text-[28px] font-bold leading-tight tracking-[-0.02em]">{children}</h1>
      {lead ? <p className="m-0 text-sm leading-normal text-text-muted">{lead}</p> : null}
    </div>
  );
}

/** Public screen without a session: brand on top, one panel in the middle of the gradient. */
export function PublicShell({ children }: { children: ReactNode }) {
  return (
    <div className="relative flex min-h-screen flex-col items-center gap-6 overflow-hidden bg-gradient-dark px-4 py-16">
      <Rings />
      <span className="relative">
        <Brand size="lg" />
      </span>
      <main className="relative flex w-full justify-center">{children}</main>
    </div>
  );
}

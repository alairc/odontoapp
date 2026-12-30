import type { ReactNode } from 'react';

const TOOTH = 'M7 3c-2.2 0-4 1.8-4 4.4 0 2.4.9 3.6 1.6 5.6.8 2.4.9 8 2.9 8 1.7 0 1.6-4.5 3-6.5.4-.6 1-.6 1.4 0 1.4 2 1.3 6.5 3 6.5 2 0 2.1-5.6 2.9-8 .7-2 1.6-3.2 1.6-5.6C21 4.8 19.2 3 17 3c-2 0-3 1.2-5 1.2S9 3 7 3z';

export function Brand() {
  return (
    <a href="/" className="relative flex items-center gap-2.5 self-start text-[21px] font-bold text-surface no-underline">
      <span className="flex size-[38px] shrink-0 items-center justify-center rounded-[10px] bg-surface text-primary">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d={TOOTH} />
        </svg>
      </span>
      OdontoApp
    </a>
  );
}

/** Rings of the dark background (decoration only). */
export function Rings() {
  return (
    <svg aria-hidden="true" width="520" height="520" viewBox="0 0 520 520" className="pointer-events-none absolute -bottom-[220px] -left-[200px] opacity-10">
      {[250, 180, 110].map((radius) => (
        <circle key={radius} cx="260" cy="260" r={radius} fill="none" stroke="#7FD9CB" strokeWidth="2" />
      ))}
    </svg>
  );
}

const ICONS = {
  mail: 'M3 7l9 6 9-6M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z',
  check: 'M5 12.5l4.5 4.5L19 7',
  alert: 'M12 8v5M12 16.5v.5M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z',
} as const;

/** Mark of a result, over its title. */
export function ResultIcon({ name }: { name: keyof typeof ICONS }) {
  return (
    <span className="flex size-16 shrink-0 items-center justify-center rounded-[18px] bg-gradient-dark-alt text-accent">
      <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d={ICONS[name]} />
      </svg>
    </span>
  );
}

/** Who to talk to; nothing while the platform has no support e-mail. */
export function Support({ email, children }: { email: string | null; children: ReactNode }) {
  return email === null ? null : (
    <p className="m-0 text-sm leading-relaxed text-text-muted">
      {children}{' '}
      <a href={`mailto:${email}`} className="font-medium text-primary underline underline-offset-2">
        {email}
      </a>
      .
    </p>
  );
}

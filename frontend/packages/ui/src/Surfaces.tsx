import type { HTMLAttributes, ReactNode } from 'react';

/** White card on the page background: 16 px corners and the soft shadow of D-050. */
export function Card({ className = '', ...props }: HTMLAttributes<HTMLElement>) {
  return <section className={`rounded-card border border-border bg-surface shadow-soft ${className}`.trim()} {...props} />;
}

export type Tone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

const tagTones: Record<Tone, string> = {
  neutral: 'bg-neutral-soft text-neutral-strong',
  primary: 'bg-primary-soft text-primary-strong',
  success: 'bg-success-soft text-success-strong',
  warning: 'bg-warning-soft text-warning-strong',
  danger: 'bg-danger-soft text-danger-strong',
};

/** Rounded tag (999 px). The text always names the state: color is never alone. */
export function Tag({ tone = 'neutral', children }: { tone?: Tone; children: ReactNode }) {
  return (
    <span className={`inline-flex h-6 items-center whitespace-nowrap rounded-tag px-2.5 text-[12.5px] font-semibold ${tagTones[tone]}`}>
      {children}
    </span>
  );
}

const noticeTones = {
  info: 'border-primary-soft bg-primary-soft text-primary-strong',
  neutral: 'border-border bg-neutral-soft text-neutral-strong',
  success: 'border-success-soft bg-success-soft text-success-strong',
} as const;

/**
 * Notice box. `status` announces it when it appears (result of an action);
 * the default `note` is static information.
 */
export function Notice({
  tone = 'info',
  live = false,
  children,
}: {
  tone?: keyof typeof noticeTones;
  live?: boolean;
  children: ReactNode;
}) {
  return (
    <div role={live ? 'status' : 'note'} className={`rounded-xl border px-4 py-3.5 text-sm leading-normal ${noticeTones[tone]}`}>
      {children}
    </div>
  );
}

/** Error box: announced at once (role="alert"), with every message of the problem. */
export function ErrorBox({ title, messages = [] }: { title: string; messages?: readonly string[] }) {
  return (
    <div role="alert" className="flex flex-col gap-1 rounded-xl border border-danger-soft bg-danger-soft px-4 py-3.5 text-sm leading-normal text-danger-strong">
      <strong className="font-semibold">{title}</strong>
      {messages.length > 0 ? (
        <ul className="list-disc pl-5">
          {messages.map((message) => (
            <li key={message}>{message}</li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

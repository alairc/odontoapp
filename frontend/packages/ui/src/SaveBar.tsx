import type { ReactNode } from 'react';

export type SaveState = 'idle' | 'dirty' | 'saved' | 'readonly';

const dots: Record<SaveState, string> = {
  idle: 'bg-[#9AA8B3]',
  readonly: 'bg-[#9AA8B3]',
  dirty: 'bg-[#D9A441]',
  saved: 'bg-[#2E9455]',
};

const texts: Record<SaveState, string> = {
  idle: 'text-text-muted',
  readonly: 'text-text-muted',
  dirty: 'text-warning-strong',
  saved: 'text-success-strong',
};

/**
 * Save bar fixed at the bottom of a long form: says what is pending and holds
 * the actions. It floats over the content, so it has the shadow (D-050).
 */
export function SaveBar({ state, message, children }: { state: SaveState; message: string; children?: ReactNode }) {
  return (
    <div
      role="region"
      aria-label="Salvar alterações"
      className="sticky bottom-3 z-30 flex flex-wrap items-center gap-2.5 rounded-[14px] border border-border bg-surface py-3 pl-5 pr-4 shadow-[0_12px_32px_rgba(16,40,48,.16)]"
    >
      <span role="status" className={`flex flex-[1_1_240px] items-center gap-2 text-sm ${texts[state]}`}>
        <i aria-hidden="true" className={`size-2 shrink-0 rounded-full ${dots[state]}`} />
        {message}
      </span>
      {children}
    </div>
  );
}

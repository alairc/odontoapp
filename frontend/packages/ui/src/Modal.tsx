import { useEffect, useId, useRef, type ReactNode } from 'react';

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export interface ModalProps {
  title: string;
  onClose: () => void;
  children: ReactNode;
  /** Buttons at the bottom, right-aligned. */
  actions?: ReactNode;
  /** alertdialog for confirmations of destructive actions. */
  alert?: boolean;
  /** Line under the title (whose agenda, which day). */
  subtitle?: ReactNode;
  /** 980 px instead of 480 px, for a form with a side panel. */
  wide?: boolean;
}

/**
 * Modal window (20 px corners, floating shadow). Focus goes inside on open,
 * Tab and Shift+Tab stay inside, Esc closes, and focus returns to the element
 * that opened it. Rendered only while open.
 */
export function Modal({ title, onClose, children, actions, alert = false, subtitle, wide = false }: ModalProps) {
  const titleId = useId();
  const panel = useRef<HTMLElement>(null);
  const close = useRef(onClose);
  useEffect(() => {
    close.current = onClose;
  });

  useEffect(() => {
    const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const focusables = () => [...(panel.current?.querySelectorAll<HTMLElement>(FOCUSABLE) ?? [])];
    (focusables()[0] ?? panel.current)?.focus();

    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        close.current();
        return;
      }
      if (event.key !== 'Tab') return;
      const items = focusables();
      const first = items[0];
      const last = items[items.length - 1];
      if (!first || !last) {
        event.preventDefault();
        return;
      }
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    };

    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      opener?.focus();
    };
  }, []);

  return (
    <div className="fixed inset-0 z-60 flex items-start justify-center overflow-y-auto bg-[rgba(2,24,29,.55)] px-4 py-18">
      <section
        ref={panel}
        role={alert ? 'alertdialog' : 'dialog'}
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
        className={`flex w-full flex-col gap-3.5 rounded-panel bg-surface p-6 shadow-float ${wide ? 'max-w-[980px]' : 'max-w-[480px]'}`}
      >
        <div className="flex flex-col gap-0.5">
          <h2 id={titleId} className="m-0 text-xl font-semibold">
            {title}
          </h2>
          {subtitle ? <span className="text-sm text-text-muted">{subtitle}</span> : null}
        </div>
        <div className="text-sm leading-normal text-neutral-strong">{children}</div>
        {actions ? <div className="flex flex-wrap justify-end gap-2 border-t border-border pt-3.5">{actions}</div> : null}
      </section>
    </div>
  );
}

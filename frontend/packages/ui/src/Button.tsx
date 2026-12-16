import type { ButtonHTMLAttributes } from 'react';

type Variant = 'primary' | 'secondary' | 'danger';

const variants: Record<Variant, string> = {
  primary: 'bg-primary font-semibold text-surface hover:bg-primary-strong',
  secondary: 'border border-border-input bg-surface font-medium text-text hover:bg-background',
  danger: 'bg-danger font-semibold text-surface hover:bg-danger-strong',
};

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: Variant;
  /** Shows the label and blocks the button while a request runs. */
  busy?: boolean;
}

/**
 * Button of the modern style (D-050): 8 px corners, 44 px tall on the phone
 * (touch target) and 40 px from 800 px up.
 */
export function Button({ variant = 'primary', busy = false, className = '', type = 'button', disabled, ...props }: ButtonProps) {
  return (
    <button
      type={type}
      disabled={disabled || busy}
      aria-busy={busy || undefined}
      className={`inline-flex h-11 items-center justify-center gap-2 whitespace-nowrap rounded-control px-4 text-sm disabled:cursor-not-allowed disabled:opacity-50 wide:h-10 ${variants[variant]} ${className}`.trim()}
      {...props}
    />
  );
}

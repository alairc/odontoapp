import { useId, type InputHTMLAttributes, type ReactNode } from 'react';

export interface FieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> {
  label: string;
  /** Help under the field. */
  hint?: ReactNode;
  /** Error message (pt-BR), from the problem+json `violations[]` of this field. */
  error?: string | undefined;
}

/**
 * Text field with its label, help and error. The error is tied to the input
 * by aria-describedby and marks it aria-invalid, so it is read with the field.
 */
export function Field({ label, hint, error, className = '', ...props }: FieldProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const errorId = `${id}-error`;
  const describedBy = [error ? errorId : null, hint ? hintId : null].filter(Boolean).join(' ') || undefined;

  return (
    <div className={`flex flex-col gap-1 ${className}`.trim()}>
      <label htmlFor={id} className="text-[13px] font-medium text-text">
        {label}
      </label>
      <input
        id={id}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
        className={`h-11 w-full rounded-control border bg-surface px-3 text-[15px] text-text disabled:bg-background disabled:text-text-muted wide:h-10 ${
          error ? 'border-danger' : 'border-border-input'
        }`}
        {...props}
      />
      {error ? (
        <span id={errorId} className="text-[13px] font-medium text-danger">
          {error}
        </span>
      ) : null}
      {hint ? (
        <span id={hintId} className="text-xs text-text-muted">
          {hint}
        </span>
      ) : null}
    </div>
  );
}

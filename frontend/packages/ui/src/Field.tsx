import { useId, type InputHTMLAttributes, type ReactNode } from 'react';

export interface FieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> {
  label: string;
  /** Help under the field. */
  hint?: ReactNode;
  /** Error message (pt-BR), from the problem+json `violations[]` of this field. */
  error?: string | undefined;
  /** Beside the label, on the right (a link such as "Esqueci minha senha"). */
  labelAside?: ReactNode;
  /** Inside the field's border, after the input (a button such as "Mostrar"). */
  trailing?: ReactNode;
}

/**
 * Text field with its label, help and error. The error is tied to the input
 * by aria-describedby and marks it aria-invalid, so it is read with the field.
 */
export function Field({ label, hint, error, labelAside, trailing, className = '', ...props }: FieldProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const errorId = `${id}-error`;
  const describedBy = [error ? errorId : null, hint ? hintId : null].filter(Boolean).join(' ') || undefined;

  return (
    <div className={`flex flex-col gap-1 ${className}`.trim()}>
      <div className="flex items-baseline justify-between gap-3">
        <label htmlFor={id} className="text-[13px] font-medium text-text">
          {label}
        </label>
        {labelAside}
      </div>
      <div
        className={`flex h-11 w-full overflow-hidden rounded-control border bg-surface has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2 has-[input:focus-visible]:outline-primary wide:h-10 ${
          error ? 'border-danger' : 'border-border-input'
        }`}
      >
        <input
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy}
          className="h-full min-w-0 flex-1 bg-transparent px-3 text-[15px] text-text outline-none disabled:bg-background disabled:text-text-muted read-only:text-text-muted"
          {...props}
        />
        {trailing}
      </div>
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

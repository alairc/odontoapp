import { useId, type ReactNode } from 'react';

export function SelectField({
  label,
  value,
  onChange,
  disabled,
  error,
  hint,
  className = '',
  children,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  disabled?: boolean;
  error?: string | undefined;
  hint?: ReactNode;
  className?: string;
  children: ReactNode;
}) {
  const id = useId();
  const describedBy = [error ? `${id}-error` : null, hint ? `${id}-hint` : null].filter(Boolean).join(' ') || undefined;

  return (
    <div className={`flex flex-col gap-1 ${className}`.trim()}>
      <label htmlFor={id} className="text-[13px] font-medium text-text">
        {label}
      </label>
      <select
        id={id}
        value={value}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
        onChange={(event) => onChange(event.target.value)}
        className={`h-11 w-full rounded-control border bg-surface px-2.5 text-[15px] text-text disabled:bg-background disabled:text-text-muted wide:h-10 ${error ? 'border-danger' : 'border-border-input'}`}
      >
        {children}
      </select>
      {error ? (
        <span id={`${id}-error`} className="text-[13px] font-medium text-danger">
          {error}
        </span>
      ) : null}
      {hint ? (
        <span id={`${id}-hint`} className="text-xs leading-snug text-text-muted">
          {hint}
        </span>
      ) : null}
    </div>
  );
}

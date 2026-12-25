import type { PrescriptionUse } from '@odontoapp/api-client';
import { useId } from 'react';

const textArea = 'w-full resize-y rounded-[10px] border bg-surface px-3 py-2.5 text-sm leading-normal text-text outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary';

/** A text with line breaks, its label, the count against the limit and the error. */
export function TextAreaField({
  label,
  value,
  onChange,
  max,
  error,
  optional = false,
  rows = 3,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  max: number;
  error?: string | undefined;
  optional?: boolean;
  rows?: number;
}) {
  const id = useId();

  return (
    <div className="flex flex-col gap-1">
      <label htmlFor={id} className="text-[13px] font-medium">
        {label} {optional ? <span className="font-normal text-text-muted">(opcional)</span> : null}
      </label>
      <textarea
        id={id}
        rows={rows}
        value={value}
        onChange={(event) => onChange(event.target.value)}
        aria-invalid={error ? true : undefined}
        aria-describedby={`${id}-hint${error ? ` ${id}-error` : ''}`}
        className={`${textArea} ${error ? 'border-danger' : 'border-border-input'}`}
      />
      <span id={`${id}-hint`} className="text-xs text-text-muted">
        {value.length.toLocaleString('pt-BR')} / {max.toLocaleString('pt-BR')} caracteres
      </span>
      {error ? (
        <span id={`${id}-error`} className="text-[13px] font-medium text-danger">
          {error}
        </span>
      ) : null}
    </div>
  );
}

export const USE_LABELS: Record<PrescriptionUse, string> = { internal: 'Interno', external: 'Externo' };

/** The use of a prescription item, in the colors of the prototype ModelosProntuario. */
export function UseTag({ use }: { use: PrescriptionUse }) {
  return (
    <span className={`inline-flex h-6 items-center whitespace-nowrap rounded-tag px-2.5 text-[12.5px] font-semibold ${use === 'internal' ? 'bg-[#E3F0FB] text-[#0F4C81]' : 'bg-[#F0EEF8] text-[#4A3F7A]'}`}>
      Uso {USE_LABELS[use].toLowerCase()}
    </span>
  );
}

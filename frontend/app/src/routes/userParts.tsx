import type { AgendaColorName, UserKind } from '@odontoapp/api-client';
import { agendaAvatar, agendaColors, Field } from '@odontoapp/ui';
import { useId, type ReactNode } from 'react';
import { UF_CODES } from '../brazil';
import { initials } from '../currentUser';

/**
 * Initials of a user; a professional's agenda colour fills the avatar or rings
 * it, whichever keeps AA contrast (T-110).
 */
export function UserAvatar({ name, kind, agendaColor, className = 'size-11 rounded-[12px] text-sm' }: { name: string; kind: UserKind; agendaColor: AgendaColorName | null; className?: string }) {
  const avatar = kind === 'professional' && agendaColor ? agendaAvatar(agendaColor) : null;
  const style = avatar === null ? undefined : avatar.kind === 'fill' ? { background: avatar.hex, color: '#FFFFFF' } : { border: `3px solid ${avatar.hex}` };

  return (
    <span aria-hidden="true" style={style} className={`flex shrink-0 items-center justify-center bg-primary-soft font-bold text-primary-strong ${className}`}>
      {initials(name)}
    </span>
  );
}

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

/** The 6 agenda colours of the legacy system (RN-IAM-016), as radio buttons. */
export function AgendaColorField({ value, onChange, disabled = false, error }: { value: AgendaColorName | null; onChange: (color: AgendaColorName) => void; disabled?: boolean; error?: string | undefined }) {
  const name = useId();

  return (
    <fieldset disabled={disabled} className="m-0 flex flex-col gap-2 border-0 p-0">
      <legend className="mb-2 p-0 text-[13px] font-medium">Cor na agenda</legend>
      <div className="flex flex-wrap gap-2">
        {(Object.keys(agendaColors) as AgendaColorName[]).map((color) => (
          <input
            key={color}
            type="radio"
            name={name}
            aria-label={agendaColors[color].label}
            checked={value === color}
            onChange={() => onChange(color)}
            style={{ background: agendaColors[color].hex }}
            className="size-11 cursor-pointer appearance-none rounded-full border-[3px] border-surface shadow-[0_0_0_1px_#D9E1E6] checked:border-text disabled:cursor-default wide:size-10"
          />
        ))}
      </div>
      <span className="text-xs text-text-muted">{value ? agendaColors[value].label : 'Nenhuma cor escolhida'} · as 6 cores vêm do sistema atual</span>
      {error ? <span className="text-[13px] font-medium text-danger">{error}</span> : null}
    </fieldset>
  );
}

/** CRO number and state of a professional (RN-IAM-016). */
export function CroFields({
  number,
  state,
  onNumber,
  onState,
  readOnly = false,
  errors,
}: {
  number: string;
  state: string;
  onNumber: (value: string) => void;
  onState: (value: string) => void;
  readOnly?: boolean;
  errors: Record<string, string>;
}) {
  return (
    <>
      <div className="grid grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-3">
        <Field label="CRO" inputMode="numeric" value={number} readOnly={readOnly} onChange={(event) => onNumber(event.target.value)} error={errors.cro_number} />
        <SelectField label="UF" value={state} disabled={readOnly} onChange={onState} error={errors.cro_state}>
          <option value="">—</option>
          {UF_CODES.map((uf) => (
            <option key={uf} value={uf}>
              {uf}
            </option>
          ))}
        </SelectField>
      </div>
      <span className="text-xs leading-snug text-text-muted">Sem CRO/UF o profissional não emite receita nem atestado. O número sai impresso nos documentos.</span>
    </>
  );
}

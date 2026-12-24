import type { PatientSummary } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { Link, useNavigate } from '@tanstack/react-router';
import { useEffect, useId, useRef, useState } from 'react';
import { useApi } from '../api';
import { initials } from '../currentUser';
import { ageText, formatPhone, PATIENTS_KEY } from '../patients';
import { errorText, useDebounced } from './PatientsPage';

/** RN-PAC-021: the search starts at 3 characters. */
export const MIN_SEARCH = 3;

function meta(patient: PatientSummary): string {
  return [patient.age === null ? null : ageText(patient.age), patient.masked_cpf === null ? null : `CPF ${patient.masked_cpf}`, patient.mobile === null ? null : formatPhone(patient.mobile)]
    .filter(Boolean)
    .join(' · ');
}

/** Ctrl+K (Cmd+K on the Mac) anywhere opens the search (RN-PAC-026). */
export function useSearchShortcut(open: () => void) {
  const latest = useRef(open);
  useEffect(() => {
    latest.current = open;
  });

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        latest.current();
      }
    };
    document.addEventListener('keydown', onKey);

    return () => document.removeEventListener('keydown', onKey);
  }, []);
}

/**
 * The patient search of every screen (RN-PAC-026): the autocomplete of
 * RN-PAC-021, at most 10 patients of the clinic; ↑ ↓ choose, Enter opens the
 * record, Esc closes and gives the focus back.
 */
export function GlobalSearch({ onClose }: { onClose: () => void }) {
  const api = useApi();
  const navigate = useNavigate();
  const inputId = useId();
  const listId = useId();
  const [typed, setTyped] = useState('');
  const [active, setActive] = useState(0);
  const term = useDebounced(typed.trim());
  const input = useRef<HTMLInputElement>(null);
  const close = useRef(onClose);
  useEffect(() => {
    close.current = onClose;
  });

  useEffect(() => {
    const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    input.current?.focus();

    return () => opener?.focus();
  }, []);

  const short = typed.trim().length < MIN_SEARCH;
  const found = useQuery({
    queryKey: [...PATIENTS_KEY, 'autocomplete', term],
    enabled: term.length >= MIN_SEARCH,
    queryFn: async () => {
      const { data } = await api.GET('/patients/autocomplete', { params: { query: { q: term } } });

      if (data === undefined) {
        throw new Error('Resposta vazia de /patients/autocomplete.');
      }

      return data.data;
    },
  });
  const results = short || term !== typed.trim() ? [] : (found.data ?? []);
  const selected = Math.min(active, Math.max(results.length - 1, 0));
  const optionId = (index: number) => `${listId}-${index}`;

  const open = (patient: PatientSummary) => {
    close.current();
    void navigate({ to: '/pacientes/$patientId', params: { patientId: patient.patient_id } });
  };

  const onKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setActive(Math.min(selected + 1, Math.max(results.length - 1, 0)));
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setActive(Math.max(selected - 1, 0));
    } else if (event.key === 'Enter') {
      const patient = results[selected];
      if (patient) {
        event.preventDefault();
        open(patient);
      }
    }
  };

  // The palette is modal: Tab and Shift+Tab go round its own controls.
  const keepFocus = (event: React.KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close.current();
      return;
    }
    if (event.key !== 'Tab') return;
    const items = [...event.currentTarget.querySelectorAll<HTMLElement>('input, button, a[href]')];
    const first = items[0];
    const last = items[items.length - 1];
    if (!first || !last) return;
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  };

  const settled = !short && term === typed.trim() && found.isSuccess;

  return (
    <div
      className="fixed inset-0 z-60 flex items-start justify-center overflow-y-auto bg-[rgba(2,24,29,.55)] px-4 py-18"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) close.current();
      }}
    >
      <div role="dialog" aria-modal="true" aria-label="Buscar paciente" onKeyDown={keepFocus} className="flex w-full max-w-[640px] flex-col overflow-hidden rounded-panel bg-surface shadow-float">
        <div className="flex items-center gap-3 border-b border-border px-4 py-3">
          <label htmlFor={inputId} className="sr-only">
            Buscar paciente por nome, CPF, celular ou e-mail
          </label>
          <input
            ref={input}
            id={inputId}
            type="search"
            autoComplete="off"
            role="combobox"
            aria-expanded={results.length > 0}
            aria-controls={listId}
            aria-autocomplete="list"
            aria-activedescendant={results.length > 0 ? optionId(selected) : undefined}
            placeholder="Buscar paciente por nome, CPF, celular ou e-mail"
            value={typed}
            onChange={(event) => {
              setTyped(event.target.value);
              setActive(0);
            }}
            onKeyDown={onKeyDown}
            className="h-11 min-w-0 flex-1 border-0 bg-transparent text-base text-text outline-none focus-visible:outline-none"
          />
          <button type="button" onClick={() => close.current()} aria-label="Fechar a busca" className="flex h-11 items-center rounded-control px-2 text-xs font-semibold text-text-muted hover:bg-background">
            Esc
          </button>
        </div>
        <div className="min-h-40 p-2.5">
          {short ? (
            <div className="flex flex-col items-center gap-1.5 px-4 py-7 text-center">
              <span className="text-[15px] font-semibold">Digite pelo menos 3 caracteres</span>
              <span className="text-sm text-text-muted">Nome, CPF (com ou sem pontos), celular ou e-mail.</span>
            </div>
          ) : found.isError ? (
            <p role="alert" className="m-0 px-4 py-7 text-center text-sm text-danger">
              {errorText(found.error)}
            </p>
          ) : !settled ? (
            <p role="status" className="m-0 px-4 py-7 text-center text-sm text-text-muted">
              Buscando…
            </p>
          ) : results.length === 0 ? (
            <div className="flex flex-col items-center gap-2 px-4 py-7 text-center">
              <span className="text-[15px] font-semibold">Nenhum paciente encontrado para “{term}”</span>
              <span className="text-sm text-text-muted">Confira a grafia ou busque pelo CPF ou celular.</span>
            </div>
          ) : (
            <>
              <div role="status" className="px-3 pb-2 pt-1 text-[13px] font-semibold text-text-muted">
                {results.length === 1 ? '1 paciente' : `${results.length} pacientes`}
              </div>
              <ul id={listId} role="listbox" aria-label="Pacientes encontrados" className="m-0 flex list-none flex-col gap-0.5 p-0">
                {results.map((patient, index) => (
                  <li
                    key={patient.patient_id}
                    id={optionId(index)}
                    role="option"
                    aria-selected={index === selected}
                    onMouseEnter={() => setActive(index)}
                    onClick={() => open(patient)}
                    className={`flex min-h-11 cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 ${index === selected ? 'bg-primary-soft' : 'hover:bg-background'}`}
                  >
                    <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-[12px] bg-primary-soft text-[13px] font-bold text-primary-strong">
                      {initials(patient.name)}
                    </span>
                    <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                      <span className="text-[15px] font-semibold">{patient.name}</span>
                      <span className="text-[13px] text-text-muted">{meta(patient)}</span>
                    </span>
                  </li>
                ))}
              </ul>
            </>
          )}
        </div>
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-border bg-background px-[18px] py-2.5 text-[13px] text-text-muted">
          <span>↑ ↓ escolher</span>
          <span>Enter abrir a ficha</span>
          <span>Esc fechar</span>
          <Link to="/pacientes" onClick={() => close.current()} className="ml-auto font-medium">
            Ver todos os pacientes
          </Link>
        </div>
      </div>
    </div>
  );
}

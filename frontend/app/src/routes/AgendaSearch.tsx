import type { FoundAppointment } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { AGENDA_KEY, longDate, STATUS_LABELS } from '../agenda';
import { useApi } from '../api';
import { appointmentTitle } from './AgendaGrid';
import { MIN_SEARCH } from './GlobalSearch';
import { errorText, useDebounced } from './PatientsPage';

function Results({ title, items, onPick }: { title: string; items: FoundAppointment[]; onPick: (item: FoundAppointment) => void }) {
  if (items.length === 0) return null;

  return (
    <section aria-label={title} className="flex flex-col">
      <h3 className="m-0 bg-[#FAFCFD] px-3.5 py-2 text-xs font-semibold uppercase tracking-[.05em] text-text-muted">{title}</h3>
      <ul className="m-0 flex list-none flex-col p-0">
        {items.map((item) => (
          <li key={item.id} className="border-t border-[#EEF2F5]">
            <button type="button" onClick={() => onPick(item)} className="flex w-full flex-col gap-0.5 px-3.5 py-2.5 text-left hover:bg-primary-soft">
              <span className="text-sm font-semibold">{appointmentTitle(item)}</span>
              <span className="text-[12.5px] text-text-muted">
                {longDate(item.date)}, {item.start}–{item.end} · {STATUS_LABELS[item.status]}
              </span>
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}

/**
 * Search on one agenda by the patient's name (RN-AGE-045, T-181): from 3
 * characters, the next and the past appointments of that professional. A
 * result opens its day with the details.
 */
export function AgendaSearch({ professionalId, professionalName, onPick }: { professionalId: string; professionalName: string; onPick: (item: FoundAppointment) => void }) {
  const api = useApi();
  const id = useId();
  const [typed, setTyped] = useState('');
  const term = useDebounced(typed.trim().replace(/\s+/g, ' '));
  const ready = term.length >= MIN_SEARCH && term === typed.trim().replace(/\s+/g, ' ');
  const found = useQuery({
    queryKey: [...AGENDA_KEY, 'search', professionalId, term],
    enabled: term.length >= MIN_SEARCH,
    queryFn: async () => {
      const { data } = await api.GET('/agendas/{professional}/appointments', { params: { path: { professional: professionalId }, query: { q: term } } });
      if (data === undefined) throw new Error('Resposta vazia da busca.');

      return data.data;
    },
  });
  const open = typed.trim().length > 0;
  const empty = found.data !== undefined && found.data.upcoming.length === 0 && found.data.past.length === 0;

  return (
    <div className="relative flex-[1_1_220px]" onKeyDown={(event) => event.key === 'Escape' && setTyped('')}>
      <label htmlFor={id} className="sr-only">
        Buscar paciente na agenda de {professionalName}
      </label>
      <input
        id={id}
        type="search"
        autoComplete="off"
        placeholder="Buscar paciente nesta agenda"
        value={typed}
        onChange={(event) => setTyped(event.target.value)}
        className="h-[38px] w-full rounded-control border border-border-input bg-surface px-3 text-sm"
      />
      {open ? (
        <div role="region" aria-label="Resultado da busca na agenda" className="absolute right-0 top-[44px] z-20 flex max-h-[420px] w-[min(400px,90vw)] flex-col overflow-y-auto rounded-xl border border-[#E3EAEE] bg-surface shadow-[0_12px_32px_rgba(16,40,48,.16)]">
          {typed.trim().length < MIN_SEARCH ? <p className="m-0 px-3.5 py-3 text-sm text-text-muted">Digite pelo menos 3 letras do nome.</p> : null}
          {ready && found.isError ? <p className="m-0 px-3.5 py-3 text-sm text-danger">{errorText(found.error)}</p> : null}
          {ready && found.isPending ? (
            <p role="status" className="m-0 px-3.5 py-3 text-sm text-text-muted">
              Buscando…
            </p>
          ) : null}
          {ready && empty ? <p className="m-0 px-3.5 py-3 text-sm text-text-muted">Nenhum agendamento de paciente com esse nome nesta agenda.</p> : null}
          {ready && found.data ? (
            <>
              <Results
                title="Próximos"
                items={found.data.upcoming}
                onPick={(item) => {
                  setTyped('');
                  onPick(item);
                }}
              />
              <Results
                title="Anteriores"
                items={found.data.past}
                onPick={(item) => {
                  setTyped('');
                  onPick(item);
                }}
              />
            </>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

import { isApiError, type PatientSummary } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Modal, Notice } from '@odontoapp/ui';
import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Link } from '@tanstack/react-router';
import { useEffect, useId, useState } from 'react';
import { shortDate } from '../agenda';
import { useApi } from '../api';
import { initials } from '../currentUser';
import { NETWORK_ERROR } from '../forms';
import { ageText, formatPhone, PATIENTS_KEY, useMyPermissions } from '../patients';
import { Icon } from './brand';

/** Wait after the last key before searching, so each letter is not a request. */
export const SEARCH_DELAY_MS = 300;

export function errorText(error: unknown): string {
  return isApiError(error) ? (error.detail ?? error.title) : NETWORK_ERROR;
}

export function useDebounced(value: string, delay = SEARCH_DELAY_MS): string {
  const [settled, setSettled] = useState(value);

  useEffect(() => {
    const timer = setTimeout(() => setSettled(value), delay);

    return () => clearTimeout(timer);
  }, [value, delay]);

  return settled;
}

/** What stops the removal (RN-PAC-031), one line each: the appointments by day and time, the plans by the server's message. */
function removalBlocks(error: unknown): string[] {
  if (!isApiError(error)) return [];

  return error.reasons.map((reason) => (reason.date ? `Agendamento em ${shortDate(reason.date)}, ${reason.start}–${reason.end}.` : reason.message));
}

/** The confirmation of RN-PAC-030, with everything that stops it (RN-PAC-031). */
export function RemovePatientDialog({ patient, onClose, onRemoved }: { patient: { patient_id: string; name: string }; onClose: () => void; onRemoved: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const remove = useMutation({
    mutationFn: async () => {
      await api.DELETE('/patients/{patient}', { params: { path: { patient: patient.patient_id } } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: PATIENTS_KEY });
      onRemoved();
    },
  });

  return (
    <Modal
      alert
      title={`Excluir ${patient.name}?`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate()}>
            Excluir paciente
          </Button>
        </>
      }
    >
      <p className="m-0">O paciente some das listas e das buscas. A ficha e o prontuário continuam guardados pelo prazo legal.</p>
      {remove.isError ? (
        <div className="mt-3">
          <ErrorBox title={errorText(remove.error)} messages={removalBlocks(remove.error)} />
        </div>
      ) : null}
    </Modal>
  );
}

function PatientRow({ patient, canRemove, onRemove }: { patient: PatientSummary; canRemove: boolean; onRemove: () => void }) {
  return (
    <li className="flex flex-wrap items-center gap-x-5 gap-y-3 border-b border-[#EEF2F5] px-4 py-3.5 last:border-b-0 hover:bg-[#F7FBFC]">
      <div className="flex min-w-0 flex-[2_1_260px] items-center gap-3">
        <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-[12px] bg-primary-soft text-[13px] font-bold text-primary-strong">
          {initials(patient.name)}
        </span>
        <div className="flex min-w-0 flex-col gap-0.5">
          <Link to="/pacientes/$patientId" params={{ patientId: patient.patient_id }} className="text-[15px] font-semibold no-underline">
            {patient.name}
          </Link>
          <span className="text-[13px] text-text-muted">{patient.age === null ? 'Sem data de nascimento' : ageText(patient.age)}</span>
        </div>
      </div>
      <div className="flex flex-[1_1_140px] flex-col gap-0.5">
        <span className="text-xs text-text-muted">CPF</span>
        <span className="text-sm">{patient.masked_cpf ?? '—'}</span>
      </div>
      <div className="flex flex-[1_1_140px] flex-col gap-0.5">
        <span className="text-xs text-text-muted">Celular</span>
        <span className="text-sm">{patient.mobile === null ? '—' : formatPhone(patient.mobile)}</span>
      </div>
      <div className="flex items-center gap-1.5">
        <Link
          to="/pacientes/$patientId"
          params={{ patientId: patient.patient_id }}
          aria-label={`Abrir ficha de ${patient.name}`}
          className="inline-flex h-11 items-center rounded-control border border-border-input bg-surface px-3.5 text-sm font-medium text-text no-underline hover:bg-background wide:h-[38px]"
        >
          Abrir ficha
        </Link>
        {canRemove ? (
          <button
            type="button"
            onClick={onRemove}
            aria-label={`Excluir ${patient.name}`}
            className="inline-flex size-11 items-center justify-center rounded-control border border-[#E9B9B4] bg-surface text-danger hover:bg-danger-soft wide:size-[38px]"
          >
            <Icon path="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" size={16} />
          </button>
        ) : null}
      </div>
    </li>
  );
}

/** Patients of the clinic: the most recent first, 25 a page, searched by name, CPF, mobile or e-mail (RN-PAC-020, RN-PAC-022). */
export function PatientsPage() {
  const api = useApi();
  const searchId = useId();
  const [typed, setTyped] = useState('');
  const term = useDebounced(typed.trim());
  const [removing, setRemoving] = useState<PatientSummary | null>(null);
  const [removed, setRemoved] = useState<string | null>(null);
  const permissions = useMyPermissions();
  const keys = permissions.data ?? [];

  const list = useInfiniteQuery({
    queryKey: [...PATIENTS_KEY, 'list', term],
    initialPageParam: null as string | null,
    queryFn: async ({ pageParam }) => {
      const query = { ...(term === '' ? {} : { q: term }), ...(pageParam === null ? {} : { cursor: pageParam }) };
      const { data } = await api.GET('/patients', { params: { query } });

      if (data === undefined) {
        throw new Error('Resposta vazia de /patients.');
      }

      return data;
    },
    getNextPageParam: (page) => page.meta.next_cursor,
  });

  const patients = list.data?.pages.flatMap((page) => page.data) ?? [];
  const searching = term !== '';

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Pacientes</h1>
          <span className="text-sm text-text-muted">Do cadastro mais recente para o mais antigo</span>
        </div>
        {keys.includes('patients.manage') ? (
          <Link
            to="/pacientes/novo"
            className="inline-flex h-[46px] items-center gap-1.5 rounded-control bg-primary px-5 text-[15px] font-semibold text-surface no-underline hover:bg-primary-strong hover:text-surface"
          >
            <Icon path="M12 5v14M5 12h14" size={18} />
            Novo paciente
          </Link>
        ) : null}
      </div>

      {removed ? (
        <Notice tone="success" live>
          {removed} foi excluído. A ficha continua guardada.
        </Notice>
      ) : null}

      <Card className="overflow-hidden">
        <div className="border-b border-[#EEF2F5] px-4 py-3.5">
          <label htmlFor={searchId} className="sr-only">
            Buscar paciente
          </label>
          <div className="relative">
            <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-text-muted">
              <Icon path="M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4" size={18} />
            </span>
            <input
              id={searchId}
              type="search"
              value={typed}
              onChange={(event) => setTyped(event.target.value)}
              placeholder="Buscar por nome, CPF, celular ou e-mail"
              className="h-11 w-full rounded-[10px] border border-border-input bg-surface pl-10 pr-3 text-[15px] text-text"
            />
          </div>
        </div>
        <div className="border-b border-[#EEF2F5] bg-[#FAFCFD] px-4 py-2.5 text-[13px] text-text-muted" aria-live="polite">
          {searching && !list.isPending
            ? patients.length === 0
              ? 'Nenhum resultado. A busca aceita nome, CPF com ou sem pontuação, celular ou e-mail.'
              : `${patients.length}${list.hasNextPage ? '+' : ''} ${patients.length === 1 ? 'paciente encontrado' : 'pacientes encontrados'} para "${term}". A busca ignora acentos e maiúsculas.`
            : 'A busca ignora acentos e maiúsculas e aceita CPF com ou sem pontuação.'}
        </div>

        {list.isPending ? (
          <p role="status" className="m-0 px-4 py-6 text-text-muted">
            Carregando…
          </p>
        ) : list.isError ? (
          <div className="p-4">
            <ErrorBox title={errorText(list.error)} />
          </div>
        ) : patients.length === 0 ? (
          <div className="flex flex-col items-center gap-2.5 px-5 py-12 text-center">
            <span className="text-base font-semibold">{searching ? `Nenhum paciente encontrado para "${term}"` : 'Nenhum paciente cadastrado ainda'}</span>
            <span className="text-sm text-text-muted">{searching ? 'Confira a grafia ou busque pelo CPF ou celular.' : 'Cadastre o primeiro paciente: só o nome é obrigatório.'}</span>
            {keys.includes('patients.manage') ? (
              <Link to="/pacientes/novo" className="inline-flex h-11 items-center rounded-control bg-primary px-4 text-sm font-semibold text-surface no-underline hover:bg-primary-strong hover:text-surface">
                Cadastrar paciente
              </Link>
            ) : null}
          </div>
        ) : (
          <>
            <ul aria-label="Pacientes" className="m-0 list-none p-0">
              {patients.map((patient) => (
                <PatientRow key={patient.patient_id} patient={patient} canRemove={keys.includes('patients.delete')} onRemove={() => setRemoving(patient)} />
              ))}
            </ul>
            <div className="flex flex-wrap items-center justify-between gap-3 bg-[#FAFCFD] px-4 py-3">
              <span className="text-[13px] text-text-muted">
                {patients.length === 1 ? 'Mostrando 1 paciente' : `Mostrando ${patients.length} pacientes`} · 25 por vez
              </span>
              {list.hasNextPage ? (
                <Button variant="secondary" busy={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
                  Mostrar mais pacientes
                </Button>
              ) : null}
            </div>
          </>
        )}
      </Card>

      {removing ? (
        <RemovePatientDialog
          patient={removing}
          onClose={() => setRemoving(null)}
          onRemoved={() => {
            setRemoved(removing.name);
            setRemoving(null);
          }}
        />
      ) : null}
    </>
  );
}

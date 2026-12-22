import { isApiError, type AffectedAppointment, type HolidayDay } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice, Tag } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { AGENDA_KEY, clinicNow, CONFIGURE, longDate, shortDate, useNow } from '../agenda';
import { useApi } from '../api';
import { useCurrentUser } from '../currentUser';
import { useMyPermissions, useProfessionals } from '../patients';
import { AffectedList } from './AffectedList';
import { errorText } from './PatientsPage';

export const HOLIDAYS_PATH = '/feriados' as const;

const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'] as const;

/** One row of the list: a national holiday, or a holiday of the clinic from one day to another. */
interface HolidayRow {
  key: string;
  name: string;
  from: string;
  to: string;
  source: HolidayDay['source'];
  blocksAgenda: boolean;
  holidayId: string | null;
}

/** The days of GET holidays, joined: the days of one clinic holiday make one row (T-174). */
function rowsOf(days: HolidayDay[]): HolidayRow[] {
  const rows: HolidayRow[] = [];

  for (const day of days) {
    const previous = day.holiday_id === null ? undefined : rows.find((row) => row.holidayId === day.holiday_id);
    if (previous) {
      previous.to = day.date;
      continue;
    }
    rows.push({ key: `${day.date}-${day.holiday_id ?? day.name}`, name: day.name, from: day.date, to: day.date, source: day.source, blocksAgenda: day.blocks_agenda, holidayId: day.holiday_id });
  }

  return rows.sort((a, b) => a.from.localeCompare(b.from));
}

const when = (row: HolidayRow) => (row.from === row.to ? longDate(row.from) : `${shortDate(row.from)} a ${shortDate(row.to)}`);

function DateBadge({ iso, past, blocks }: { iso: string; past: boolean; blocks: boolean }) {
  return (
    <span aria-hidden="true" className={`flex w-12 shrink-0 flex-col items-center rounded-[10px] border py-1 ${past ? 'border-[#E3EAEE] bg-[#F5F8FA] text-text-muted' : blocks ? 'border-[#BFDDE2] bg-primary-soft text-primary-strong' : 'border-[#D9E1E6] bg-surface text-primary-strong'}`}>
      <b className="text-lg leading-tight">{iso.slice(8, 10)}</b>
      <span className="text-[11px] uppercase text-text-muted">{MONTHS[Number(iso.slice(5, 7)) - 1]}</span>
    </span>
  );
}

/**
 * Holidays (prototype FeriadosClinica, RN-AGE-040, D-061): the national ones,
 * computed by the platform, and those of the clinic, which close the agenda or
 * only warn. Creating and removing ask schedule.configure.
 */
export function HolidaysPage() {
  const api = useApi();
  const queryClient = useQueryClient();
  const me = useCurrentUser();
  const professionals = useProfessionals();
  const permissions = useMyPermissions();
  const canConfigure = (permissions.data ?? []).includes(CONFIGURE);
  const today = clinicNow(me.data?.timeZone ?? 'America/Sao_Paulo', useNow()).date;
  const thisYear = Number(today.slice(0, 4));
  const [year, setYear] = useState(thisYear);
  const [showPast, setShowPast] = useState(false);
  const [creating, setCreating] = useState(false);
  const [removing, setRemoving] = useState<HolidayRow | null>(null);
  const [result, setResult] = useState<{ message: string; affected: AffectedAppointment[] } | null>(null);
  const holidays = useQuery({
    queryKey: [...AGENDA_KEY, 'holidays', year],
    enabled: me.data !== undefined,
    queryFn: async () => {
      const { data } = await api.GET('/holidays', { params: { query: { from: `${year}-01-01`, to: `${year}-12-31` } } });
      if (data === undefined) throw new Error('Resposta vazia dos feriados.');

      return rowsOf(data.data);
    },
  });
  const remove = useMutation({
    mutationFn: async (row: HolidayRow) => {
      await api.DELETE('/clinic-holidays/{holiday}', { params: { path: { holiday: row.holidayId ?? '' } } });
    },
    onSuccess: async (_, row) => {
      setRemoving(null);
      setResult({ message: `${row.name} excluído.`, affected: [] });
      await queryClient.invalidateQueries({ queryKey: AGENDA_KEY });
    },
  });

  const rows = holidays.data ?? [];
  const past = rows.filter((row) => row.to < today);
  const shown = showPast ? rows : rows.filter((row) => row.to >= today);
  const upcoming = rows.filter((row) => row.to >= today);
  const next = year === thisYear ? upcoming[0] : undefined;

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Feriados</h1>
          <span className="text-sm text-text-muted">O nome do feriado aparece na agenda. Agendar continua possível, a não ser que o feriado bloqueie a agenda.</span>
        </div>
        {canConfigure ? (
          <Button
            onClick={() => {
              setResult(null);
              setCreating(true);
            }}
          >
            + Novo feriado da clínica
          </Button>
        ) : null}
      </div>

      <Notice tone="neutral">Os feriados nacionais entram sozinhos. Os estaduais e municipais ainda não: cadastre os da sua cidade como feriado da clínica.</Notice>

      {result ? (
        <div role="status" className={`flex flex-col gap-2 rounded-xl border px-4 py-3.5 text-sm ${result.affected.length > 0 ? 'border-warning-soft bg-warning-soft text-warning-strong' : 'border-success-soft bg-success-soft text-success-strong'}`}>
          <strong className="font-semibold">{result.message}</strong>
          {result.affected.length > 0 ? (
            <>
              <span className="text-[13px]">{result.affected.length === 1 ? '1 agendamento cai nesses dias. Ele continua marcado: remarque ou cancele na agenda.' : `${result.affected.length} agendamentos caem nesses dias. Eles continuam marcados: remarque ou cancele na agenda.`}</span>
              <AffectedList affected={result.affected} professionals={professionals.data ?? []} withProfessional />
            </>
          ) : null}
        </div>
      ) : null}

      {next ? (
        <div role="status" className="flex flex-wrap items-center gap-3.5 rounded-[14px] border border-[#BFDDE2] bg-[#F2F8F9] px-[18px] py-3.5">
          <DateBadge iso={next.from} past={false} blocks={next.blocksAgenda} />
          <span className="flex flex-[1_1_280px] flex-col gap-0.5 text-primary-strong">
            <b className="text-[15px]">
              Próximo: {next.name}, {when(next)}
            </b>
            <span className="text-[13px]">
              {next.blocksAgenda ? 'Bloqueia a agenda de todos os profissionais' : 'Aparece só como aviso na agenda'} · {next.source === 'clinic' ? 'Da clínica' : 'Nacional'}
            </span>
          </span>
        </div>
      ) : null}

      <Card aria-label={`Feriados de ${year}`} className="overflow-hidden">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#EEF2F5] px-5 py-3.5">
          <div role="tablist" aria-label="Ano" className="inline-flex overflow-hidden rounded-[10px] border border-border-input">
            {[thisYear, thisYear + 1].map((value, index) => (
              <button
                key={value}
                type="button"
                role="tab"
                aria-selected={year === value}
                onClick={() => {
                  setYear(value);
                  setShowPast(false);
                }}
                className={`h-9 px-4 text-sm font-medium ${index > 0 ? 'border-l border-border-input' : ''} ${year === value ? 'bg-primary text-surface' : 'bg-surface text-text'}`}
              >
                {value}
              </button>
            ))}
          </div>
          {holidays.data ? <span className="text-[13px] text-text-muted">{`${upcoming.filter((row) => row.blocksAgenda).length} de ${upcoming.length} próximos bloqueiam a agenda`}</span> : null}
        </div>
        {holidays.isError ? (
          <div className="p-5">
            <ErrorBox title={errorText(holidays.error)} />
          </div>
        ) : null}
        {holidays.isPending ? (
          <p role="status" className="m-0 px-5 py-4 text-text-muted">
            Carregando os feriados…
          </p>
        ) : null}
        {past.length > 0 ? (
          <button type="button" aria-expanded={showPast} onClick={() => setShowPast(!showPast)} className="flex w-full items-center gap-2 border-b border-[#EEF2F5] px-5 py-3 text-left text-[13px] font-medium text-primary">
            {showPast ? `Esconder os ${past.length} que já passaram` : `Mostrar os ${past.length} que já passaram`}
          </button>
        ) : null}
        <ul className="m-0 list-none p-0">
          {shown.map((row) => {
            const gone = row.to < today;

            return (
              <li key={row.key} aria-label={row.name} className={`flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-[#EEF2F5] px-5 py-3 ${gone ? 'bg-[#FAFBFC]' : 'bg-surface'}`}>
                <DateBadge iso={row.from} past={gone} blocks={row.blocksAgenda} />
                <span className="flex min-w-0 flex-[1_1_240px] flex-col gap-0.5">
                  <b className={`text-[15px] ${row.source === 'clinic' ? 'font-semibold' : 'font-medium'} ${gone ? 'text-text-muted' : 'text-text'}`}>{row.name}</b>
                  <span className="text-[12.5px] text-text-muted">{when(row)}</span>
                </span>
                <Tag tone={row.source === 'clinic' ? 'primary' : 'neutral'}>{row.source === 'clinic' ? 'Da clínica' : 'Nacional'}</Tag>
                <span className="w-36 text-[12.5px] text-text-muted">{gone ? 'já passou' : row.blocksAgenda ? 'Bloqueia a agenda' : 'Só aviso'}</span>
                {canConfigure && row.source === 'clinic' && !gone ? (
                  <Button variant="secondary" aria-label={`Excluir ${row.name}`} onClick={() => setRemoving(row)}>
                    Excluir
                  </Button>
                ) : null}
              </li>
            );
          })}
        </ul>
        {holidays.data && shown.length === 0 ? <p className="m-0 px-5 py-4 text-sm text-text-muted">Nenhum feriado pela frente neste ano.</p> : null}
      </Card>

      {creating ? (
        <HolidayDialog
          today={today}
          onClose={() => setCreating(false)}
          onSaved={(saved) => {
            setCreating(false);
            setResult(saved);
          }}
        />
      ) : null}
      {removing ? (
        <Modal
          alert
          title={`Excluir ${removing.name}?`}
          onClose={() => setRemoving(null)}
          actions={
            <>
              <Button variant="secondary" onClick={() => setRemoving(null)}>
                Manter
              </Button>
              <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate(removing)}>
                Excluir feriado
              </Button>
            </>
          }
        >
          <div className="flex flex-col gap-3 text-sm">
            <p className="m-0">
              {when(removing)}. {removing.blocksAgenda ? 'A agenda volta a abrir nesses dias.' : 'O aviso sai da agenda.'}
            </p>
            {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
          </div>
        </Modal>
      ) : null}
    </>
  );
}

/** New holiday of the clinic: name, from a day to another (empty: one day), and whether it closes every agenda. */
function HolidayDialog({ today, onClose, onSaved }: { today: string; onClose: () => void; onSaved: (result: { message: string; affected: AffectedAppointment[] }) => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [name, setName] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [blocks, setBlocks] = useState(true);
  const save = useMutation({
    mutationFn: async () => {
      const { data } = await api.POST('/clinic-holidays', { body: { name: name.trim() || null, from: from || null, to: to || null, blocks_agenda: blocks } });
      if (data === undefined) throw new Error('Resposta vazia do feriado.');

      return { message: `${data.data.name} criado.`, affected: data.affected };
    },
    onSuccess: async (saved) => {
      await queryClient.invalidateQueries({ queryKey: AGENDA_KEY });
      onSaved(saved);
    },
  });
  const fieldError = (field: string) => (isApiError(save.error) ? save.error.violationsOf(field)[0]?.message : undefined);
  const fieldBound = isApiError(save.error) && save.error.violations.length > 0;

  return (
    <Modal
      title="Novo feriado da clínica"
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button busy={save.isPending} onClick={() => save.mutate()}>
            Salvar feriado
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-4">
        {save.isError && !fieldBound ? <ErrorBox title={errorText(save.error)} /> : null}
        <Field label="Nome" required maxLength={80} value={name} onChange={(event) => setName(event.target.value)} error={fieldError('name')} />
        <div className="grid grid-cols-2 gap-3">
          <Field label="De" type="date" required min={today} value={from} onChange={(event) => setFrom(event.target.value)} error={fieldError('from')} />
          <Field label="Até (opcional)" type="date" min={from || today} value={to} onChange={(event) => setTo(event.target.value)} hint="Vazio = um dia só." error={fieldError('to')} />
        </div>
        <button
          type="button"
          role="switch"
          aria-checked={blocks}
          onClick={() => setBlocks(!blocks)}
          className={`flex items-center gap-3 rounded-[14px] px-4 py-3 text-left ${blocks ? 'border-2 border-primary bg-[#F2F8F9]' : 'border border-[#D9E1E6] bg-surface'}`}
        >
          <span className="flex flex-1 flex-col gap-0.5">
            <b className="text-sm text-text">Bloquear a agenda nesses dias</b>
            <span className="text-[12.5px] leading-snug text-text-muted">Vale para a agenda de todos os profissionais. Sem bloqueio, o feriado só aparece como aviso.</span>
          </span>
          <span aria-hidden="true" className={`relative h-6 w-[42px] shrink-0 rounded-full ${blocks ? 'bg-primary' : 'bg-[#7D8FA0]'}`}>
            <i className={`absolute left-[3px] top-[3px] size-[18px] rounded-full bg-surface ${blocks ? 'translate-x-[18px]' : ''}`} />
          </span>
        </button>
        <span className="text-[12.5px] text-text-muted">Agendamentos que já caem nesses dias não são cancelados: depois de salvar, mostramos a lista para remarcar.</span>
      </div>
    </Modal>
  );
}

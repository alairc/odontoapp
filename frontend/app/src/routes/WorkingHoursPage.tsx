import { isApiError, type AffectedAppointment, type Professional, type WorkingHoursGrid, type WorkingHoursInput } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Notice, SaveBar, type SaveState } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { AGENDA_KEY, clinicNow, CONFIGURE, minutesOf, SHORT_WEEKDAYS, shortDate, startingProfessional, timeOf, useNow } from '../agenda';
import { useApi } from '../api';
import { useCurrentUser } from '../currentUser';
import { useMyPermissions, useProfessionals } from '../patients';
import { AffectedList } from './AffectedList';
import { errorText } from './PatientsPage';
import { UserAvatar } from './userParts';

export const WORKING_HOURS_PATH = '/horarios' as const;

const DAY_NAMES = ['Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'] as const;
const SLOTS = [15, 30, 60] as const;
const DAY_DEFAULT = { start: 8 * 60, end: 19 * 60 };

/** The grid being edited: hours by ISO weekday (null: does not attend) and the slots closed every week ("weekday-minutes"). */
interface Draft {
  slot: number;
  days: Record<number, { start: number; end: number } | null>;
  blocks: string[];
}

const blockKey = (weekday: number, minutes: number) => `${weekday}-${minutes}`;

function draftOf(grid: WorkingHoursGrid): Draft {
  const days: Draft['days'] = {};
  for (let weekday = 1; weekday <= 7; weekday += 1) {
    const day = grid.days.find((item) => item.weekday === weekday);
    days[weekday] = day ? { start: minutesOf(day.start), end: minutesOf(day.end) } : null;
  }

  return { slot: grid.slot_minutes, days, blocks: grid.weekly_blocks.map((block) => blockKey(block.weekday, minutesOf(block.start))) };
}

/** The blocks that still fall on a slot inside the hours of their day. */
function keptBlocks(draft: Draft): string[] {
  return draft.blocks.filter((key) => {
    const [weekday = 0, minutes = 0] = key.split('-').map(Number);
    const day = draft.days[weekday];

    return day !== null && day !== undefined && minutes % draft.slot === 0 && minutes >= day.start && minutes + draft.slot <= day.end;
  });
}

function inputOf(draft: Draft, effectiveFrom: string): WorkingHoursInput {
  const days = Object.entries(draft.days)
    .filter((entry): entry is [string, { start: number; end: number }] => entry[1] !== null)
    .map(([weekday, day]) => ({ weekday: Number(weekday), start: timeOf(day.start), end: timeOf(day.end) }));
  const weekly_blocks = keptBlocks(draft)
    .map((key) => key.split('-').map(Number) as [number, number])
    .sort((a, b) => a[0] - b[0] || a[1] - b[1])
    .map(([weekday, minutes]) => ({ weekday, start: timeOf(minutes) }));

  return { effective_from: effectiveFrom, slot_minutes: draft.slot, days, weekly_blocks };
}

/** The version that holds on a day: the last one starting on it or before (RN-AGE-007). */
function versionOn(current: WorkingHoursGrid, scheduled: WorkingHoursGrid[], date: string): WorkingHoursGrid {
  return scheduled.filter((version) => (version.effective_from ?? '') <= date).at(-1) ?? current;
}

/** "3 horas bloqueadas por semana", "1,5 hora bloqueada por semana" */
function blockedText(count: number, slot: number): string {
  if (count === 0) return 'Nenhum bloqueio';
  const hours = (count * slot) / 60;
  const text = String(hours).replace('.', ',');

  return hours < 2 ? `${text} hora bloqueada por semana` : `${text} horas bloqueadas por semana`;
}

/** Hours of each professional's grid (prototype ConfigHorarios, RN-AGE-002, 006, 007, 021). Changing it asks schedule.configure. */
export function WorkingHoursPage() {
  const me = useCurrentUser();
  const professionals = useProfessionals();
  const [chosen, setChosen] = useState<string | null>(null);

  const title = (
    <div className="flex flex-col gap-1">
      <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Horários da agenda</h1>
      <span className="text-sm text-text-muted">Cada profissional tem a própria grade. Mudanças não apagam nem movem agendamentos já marcados.</span>
    </div>
  );
  const failure = me.error ?? professionals.error;
  if (failure) {
    return (
      <>
        {title}
        <ErrorBox title={errorText(failure)} />
      </>
    );
  }
  if (me.data === undefined || professionals.data === undefined) {
    return (
      <>
        {title}
        <p role="status" className="m-0 text-text-muted">
          Carregando os horários…
        </p>
      </>
    );
  }

  const professionalId = chosen ?? startingProfessional(professionals.data, null, me.data.user.id);
  const professional = professionals.data.find((item) => item.user_id === professionalId);

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        {title}
        <div role="tablist" aria-label="Profissional" className="flex flex-wrap gap-2">
          {professionals.data.map((item) => (
            <button
              key={item.user_id}
              type="button"
              role="tab"
              aria-selected={item.user_id === professionalId}
              onClick={() => setChosen(item.user_id)}
              className={`inline-flex h-10 items-center gap-2 rounded-full py-0 pl-1.5 pr-3.5 text-sm font-medium ${item.user_id === professionalId ? 'border-2 border-primary bg-[#F2F8F9]' : 'border border-[#D9E1E6] bg-surface'}`}
            >
              <UserAvatar name={item.name} kind="professional" agendaColor={item.agenda_color} className="size-7 rounded-full text-[11px]" />
              {item.name}
            </button>
          ))}
        </div>
      </div>
      {professional ? (
        <GridEditor key={professional.user_id} professional={professional} professionals={professionals.data} timeZone={me.data.timeZone} />
      ) : (
        <Notice tone="neutral">A clínica ainda não tem profissionais com agenda. Convide um profissional em Configurações › Usuários.</Notice>
      )}
    </>
  );
}

function GridEditor({ professional, professionals, timeZone }: { professional: Professional; professionals: Professional[]; timeZone: string }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const today = clinicNow(timeZone, useNow()).date;
  const permissions = useMyPermissions();
  const canConfigure = (permissions.data ?? []).includes(CONFIGURE);
  const grid = useQuery({
    queryKey: [...AGENDA_KEY, 'working-hours', professional.user_id],
    queryFn: async () => {
      const { data } = await api.GET('/agendas/{professional}/working-hours', { params: { path: { professional: professional.user_id } } });
      if (data === undefined) throw new Error('Resposta vazia dos horários.');

      return data.data;
    },
  });
  const [effectiveFrom, setEffectiveFrom] = useState(today);
  const [edited, setEdited] = useState<Draft | null>(null);
  const [saved, setSaved] = useState<{ affected: AffectedAppointment[]; from: string } | null>(null);
  const fromId = useId();

  const save = useMutation({
    mutationFn: async (draft: Draft) => {
      const { data } = await api.PUT('/agendas/{professional}/working-hours', { params: { path: { professional: professional.user_id } }, body: inputOf(draft, effectiveFrom) });

      return data?.data.affected ?? [];
    },
    onSuccess: async (affected) => {
      setSaved({ affected, from: effectiveFrom });
      setEdited(null);
      await queryClient.invalidateQueries({ queryKey: AGENDA_KEY });
    },
  });

  if (grid.isError) return <ErrorBox title={errorText(grid.error)} />;
  if (grid.data === undefined) {
    return (
      <p role="status" className="m-0 text-text-muted">
        Carregando a grade…
      </p>
    );
  }

  const base = draftOf(versionOn(grid.data.current, grid.data.scheduled, effectiveFrom));
  const draft = edited ?? base;
  const change = (next: Draft) => {
    setEdited(next);
    setSaved(null);
    save.reset();
  };
  const setDay = (weekday: number, day: { start: number; end: number } | null) => change({ ...draft, days: { ...draft.days, [weekday]: day } });
  const setSlot = (slot: number) => {
    const days: Draft['days'] = {};
    for (const [weekday, day] of Object.entries(draft.days)) {
      days[Number(weekday)] = day === null ? null : { start: Math.ceil(day.start / slot) * slot, end: Math.max(Math.floor(day.end / slot) * slot, Math.ceil(day.start / slot) * slot + slot) };
    }
    change({ slot, days, blocks: draft.blocks.filter((key) => Number(key.split('-')[1]) % slot === 0) });
  };

  const active = [1, 2, 3, 4, 5, 6, 7].filter((weekday) => draft.days[weekday]);
  const blocks = keptBlocks(draft);
  const first = Math.min(...active.map((weekday) => draft.days[weekday]?.start ?? DAY_DEFAULT.start));
  const last = Math.max(...active.map((weekday) => draft.days[weekday]?.end ?? DAY_DEFAULT.end));
  const rows = active.length === 0 ? [] : Array.from({ length: (last - first) / draft.slot }, (_, index) => first + index * draft.slot);
  const times = Array.from({ length: 1440 / draft.slot }, (_, index) => index * draft.slot);
  const replaced = grid.data.scheduled.filter((version) => (version.effective_from ?? '') >= effectiveFrom);
  const violations = isApiError(save.error) ? save.error.violations.filter((item) => item.field !== 'effective_from').map((item) => item.message) : [];
  const state: SaveState = !canConfigure ? 'readonly' : edited !== null ? 'dirty' : saved ? 'saved' : 'idle';
  const message =
    state === 'readonly'
      ? 'Só quem tem a permissão de configurar a agenda muda os horários.'
      : state === 'dirty'
        ? `A grade vale para ${professional.name} a partir de ${shortDate(effectiveFrom)}.`
        : state === 'saved'
          ? `Horários salvos. Valem a partir de ${shortDate(saved?.from ?? effectiveFrom)}.`
          : 'Nenhuma alteração.';

  return (
    <>
      {grid.data.scheduled.length > 0 ? (
        <Notice tone="neutral">
          <ul className="m-0 list-none p-0">
            {grid.data.scheduled.map((version) => (
              <li key={version.effective_from}>Mudança agendada: uma grade nova vale a partir de {shortDate(version.effective_from ?? '')}.</li>
            ))}
          </ul>
        </Notice>
      ) : null}

      <div className="flex flex-wrap items-start gap-6">
        <Card aria-labelledby="h-days" className="min-w-0 flex-[1_1_380px] overflow-hidden">
          <div className="flex items-center justify-between gap-2 border-b border-[#EEF2F5] px-5 py-3.5">
            <h2 id="h-days" className="m-0 text-[17px] font-semibold">
              Expediente por dia
            </h2>
            <span className="text-[13px] text-text-muted">{active.length === 1 ? '1 dia de atendimento' : `${active.length} dias de atendimento`}</span>
          </div>
          <ul className="m-0 list-none p-0">
            {DAY_NAMES.map((name, index) => {
              const weekday = index + 1;
              const day = draft.days[weekday] ?? null;

              return (
                <li key={name} className={`flex min-h-14 flex-wrap items-center gap-3 border-b border-[#EEF2F5] px-5 py-2 ${day ? 'bg-surface' : 'bg-[#FAFBFC]'}`}>
                  <button
                    type="button"
                    role="switch"
                    aria-checked={day !== null}
                    aria-label={`Atende ${index < 5 ? `na ${name.toLowerCase()}-feira` : `no ${name.toLowerCase()}`}`}
                    disabled={!canConfigure}
                    onClick={() => setDay(weekday, day ? null : { start: Math.ceil(DAY_DEFAULT.start / draft.slot) * draft.slot, end: DAY_DEFAULT.end })}
                    className={`relative h-6 w-[42px] shrink-0 rounded-full disabled:opacity-60 ${day ? 'bg-primary' : 'bg-[#7D8FA0]'}`}
                  >
                    <i aria-hidden="true" className={`absolute left-[3px] top-[3px] size-[18px] rounded-full bg-surface transition-transform ${day ? 'translate-x-[18px]' : ''}`} />
                  </button>
                  <b className={`w-20 text-sm ${day ? 'text-text' : 'text-text-muted'}`}>{name}</b>
                  {day ? (
                    <span className="flex flex-wrap items-center gap-2">
                      <select aria-label={`Início de ${name}`} value={day.start} disabled={!canConfigure} onChange={(event) => setDay(weekday, { start: Number(event.target.value), end: Math.max(day.end, Number(event.target.value) + draft.slot) })} className="h-10 rounded-control border border-border-input bg-surface px-2 text-sm">
                        {times.filter((minutes) => minutes < 1440 - draft.slot).map((minutes) => (
                          <option key={minutes} value={minutes}>
                            {timeOf(minutes)}
                          </option>
                        ))}
                      </select>
                      <span className="text-[13px] text-text-muted">até</span>
                      <select aria-label={`Fim de ${name}`} value={day.end} disabled={!canConfigure} onChange={(event) => setDay(weekday, { start: day.start, end: Number(event.target.value) })} className="h-10 rounded-control border border-border-input bg-surface px-2 text-sm">
                        {times.filter((minutes) => minutes > day.start).map((minutes) => (
                          <option key={minutes} value={minutes}>
                            {timeOf(minutes)}
                          </option>
                        ))}
                      </select>
                    </span>
                  ) : (
                    <span className="rounded-full bg-[#F0F4F6] px-2.5 py-0.5 text-[12.5px] font-semibold text-text-muted">Não atende</span>
                  )}
                </li>
              );
            })}
          </ul>
          <div className="flex flex-wrap items-center gap-x-3.5 gap-y-2.5 bg-[#F7FAFB] px-5 py-4">
            <span id="h-slot" className="text-[13px] font-medium">
              Duração do horário
            </span>
            <div role="radiogroup" aria-labelledby="h-slot" className="inline-flex overflow-hidden rounded-[10px] border border-border-input">
              {SLOTS.map((slot, index) => (
                <button
                  key={slot}
                  type="button"
                  role="radio"
                  aria-checked={draft.slot === slot}
                  disabled={!canConfigure}
                  onClick={() => setSlot(slot)}
                  className={`h-9 px-4 text-sm font-medium ${index > 0 ? 'border-l border-border-input' : ''} ${draft.slot === slot ? 'bg-primary text-surface' : 'bg-surface text-text'}`}
                >
                  {slot} min
                </button>
              ))}
            </div>
          </div>
        </Card>

        <Card aria-labelledby="h-blocks" className="min-w-0 flex-[2_1_480px] overflow-hidden">
          <div className="flex flex-wrap items-start justify-between gap-2 border-b border-[#EEF2F5] px-5 py-3.5">
            <div className="flex flex-col gap-0.5">
              <h2 id="h-blocks" className="m-0 text-[17px] font-semibold">
                Bloqueios semanais
              </h2>
              <span className="text-[13px] leading-snug text-text-muted">Clique nos horários fechados toda semana, como o almoço. Horário bloqueado não aceita agendamento.</span>
            </div>
            <span className="rounded-full bg-[#EEF2F6] px-2.5 py-0.5 text-[12.5px] font-semibold text-neutral-strong">{blockedText(blocks.length, draft.slot)}</span>
          </div>
          {active.length === 0 ? (
            <p className="m-0 px-5 py-4 text-sm text-text-muted">Escolha ao menos um dia de atendimento.</p>
          ) : (
            <div className="overflow-x-auto px-5 py-4">
              <div role="group" aria-label="Horários de cada dia" className="grid gap-[3px]" style={{ minWidth: 60 + active.length * 64, gridTemplateColumns: `52px repeat(${active.length}, minmax(0, 1fr))` }}>
                <span />
                {active.map((weekday) => (
                  <span key={weekday} className="self-center text-center text-xs font-semibold text-neutral-strong">
                    {SHORT_WEEKDAYS[weekday - 1]}
                  </span>
                ))}
                {rows.map((minutes) => (
                  <Row key={minutes} minutes={minutes} active={active} draft={draft} blocks={blocks} disabled={!canConfigure} onToggle={(key, on) => change({ ...draft, blocks: on ? blocks.filter((item) => item !== key) : [...blocks, key] })} />
                ))}
              </div>
            </div>
          )}
        </Card>
      </div>

      <Card aria-labelledby={fromId} className="flex flex-col gap-3.5 px-[22px] py-5">
        <h2 id={fromId} className="m-0 text-[17px] font-semibold">
          Vigência
        </h2>
        <div className="flex flex-wrap items-end gap-3">
          <Field
            label="Vale a partir de"
            type="date"
            min={today}
            value={effectiveFrom}
            disabled={!canConfigure}
            onChange={(event) => {
              if (!event.target.value) return;
              setEffectiveFrom(event.target.value);
              setSaved(null);
            }}
            hint="Antes dessa data, vale a grade anterior."
            error={isApiError(save.error) ? save.error.violationsOf('effective_from')[0]?.message : undefined}
            className="max-w-[220px]"
          />
        </div>
        {replaced.length > 0 && edited !== null ? <Notice tone="neutral">Salvar a partir de {shortDate(effectiveFrom)} substitui a mudança já agendada para {replaced.map((version) => shortDate(version.effective_from ?? '')).join(', ')}.</Notice> : null}
        {save.isError ? <ErrorBox title={errorText(save.error)} messages={violations} /> : null}
        {saved && saved.affected.length > 0 ? (
          <div role="status" className="flex flex-col gap-2 rounded-xl border border-warning-soft bg-warning-soft px-4 py-3.5 text-warning-strong">
            <strong className="text-sm font-semibold">
              {saved.affected.length === 1 ? '1 agendamento ficou fora da grade nova.' : `${saved.affected.length} agendamentos ficaram fora da grade nova.`}
            </strong>
            <span className="text-[13px]">Eles continuam marcados. Remarque na agenda ou mantenha, como preferir.</span>
            <AffectedList affected={saved.affected} professionals={professionals} />
          </div>
        ) : null}
      </Card>

      <SaveBar state={state} message={message}>
        {state === 'dirty' ? (
          <>
            <Button
              variant="secondary"
              onClick={() => {
                setEdited(null);
                save.reset();
              }}
            >
              Descartar
            </Button>
            <Button busy={save.isPending} onClick={() => save.mutate(draft)}>
              Salvar horários
            </Button>
          </>
        ) : null}
      </SaveBar>
    </>
  );
}

/** One row of the weekly blocks: a button per day, or a closed cell outside the day's hours. */
function Row({ minutes, active, draft, blocks, disabled, onToggle }: { minutes: number; active: number[]; draft: Draft; blocks: string[]; disabled: boolean; onToggle: (key: string, on: boolean) => void }) {
  return (
    <>
      <span className="self-center text-[11px] text-text-muted">{minutes % 60 === 0 ? timeOf(minutes) : ''}</span>
      {active.map((weekday) => {
        const day = draft.days[weekday];
        const key = blockKey(weekday, minutes);
        const inside = day !== null && day !== undefined && minutes >= day.start && minutes + draft.slot <= day.end;
        const on = blocks.includes(key);

        return inside ? (
          <button
            key={key}
            type="button"
            aria-pressed={on}
            aria-label={`${SHORT_WEEKDAYS[weekday - 1]} ${timeOf(minutes)}, ${on ? 'bloqueado' : 'livre'}`}
            disabled={disabled}
            onClick={() => onToggle(key, on)}
            className={`h-[22px] rounded-[5px] border ${on ? 'border-[#9AA8B3] bg-[repeating-linear-gradient(135deg,#C9D3DA_0,#C9D3DA_4px,#E3E9ED_4px,#E3E9ED_8px)]' : 'border-[#D9E1E6] bg-surface hover:bg-primary-soft'}`}
          />
        ) : (
          <span key={key} aria-hidden="true" className="h-[22px] rounded-[5px] bg-[repeating-linear-gradient(135deg,#EEF2F5_0,#EEF2F5_4px,#F7F9FA_4px,#F7F9FA_8px)]" />
        );
      })}
    </>
  );
}

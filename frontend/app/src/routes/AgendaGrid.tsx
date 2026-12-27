import type { AgendaAppointment, AgendaDay } from '@odontoapp/api-client';
import { statusColors } from '@odontoapp/ui';
import type { ReactNode } from 'react';
import { minutesOf, STATUS_LABELS, STATUS_TONES, timeOf } from '../agenda';

/** Height of 30 minutes on the grid, as in the prototypes (34 px). */
const HALF_HOUR_PX = 34;
const PX_PER_MINUTE = HALF_HOUR_PX / 30;
const DEFAULT_RANGE = { start: 8 * 60, end: 18 * 60 };

export interface GridColumn {
  key: string;
  /** Header of the column: the day, or the professional in the side-by-side view. */
  header: ReactNode;
  /** Words that open the label of each item, so a screen reader knows the column. */
  context: string;
  day: AgendaDay;
  today: boolean;
}

/** The hours the grid shows: from the earliest start to the latest end of the columns, by whole hours. */
export function gridRange(days: AgendaDay[]): { start: number; end: number } {
  const starts: number[] = [];
  const ends: number[] = [];

  for (const day of days) {
    if (day.hours !== null) {
      starts.push(minutesOf(day.hours.start));
      ends.push(minutesOf(day.hours.end));
    }
    for (const item of day.appointments) {
      starts.push(minutesOf(item.start));
      ends.push(minutesOf(item.end));
    }
  }

  if (starts.length === 0) return DEFAULT_RANGE;

  return { start: Math.floor(Math.min(...starts) / 60) * 60, end: Math.min(24 * 60, Math.ceil(Math.max(...ends) / 60) * 60) };
}

/** A time freed by a cancellation or a rescheduling (RN-AGE-051, T-186). */
export type ReleasedTime = AgendaDay['released'][number];

/** "2 pedidos da lista de espera combinam" */
export function waitlistText(count: number): string {
  if (count === 0) return 'nenhum pedido da lista de espera combina';

  return count === 1 ? '1 pedido da lista de espera combina' : `${count} pedidos da lista de espera combinam`;
}

export const releasedKey = (column: string, slot: ReleasedTime) => `${column}|${slot.start}`;

/** Side-by-side lanes for items that share time (a cancelled one under the new one, or under a released time). */
function lanes(items: { id: string; start: string; end: string }[]): Map<string, { lane: number; of: number }> {
  const sorted = [...items].sort((a, b) => minutesOf(a.start) - minutesOf(b.start) || minutesOf(a.end) - minutesOf(b.end));
  const result = new Map<string, { lane: number; of: number }>();
  let cluster: { id: string; lane: number }[] = [];
  let laneEnds: number[] = [];
  let clusterEnd = -1;
  const close = () => {
    for (const item of cluster) result.set(item.id, { lane: item.lane, of: laneEnds.length });
    cluster = [];
    laneEnds = [];
  };

  for (const item of sorted) {
    const start = minutesOf(item.start);
    if (start >= clusterEnd) close();
    let lane = laneEnds.findIndex((end) => end <= start);
    if (lane === -1) {
      lane = laneEnds.length;
      laneEnds.push(0);
    }
    laneEnds[lane] = minutesOf(item.end);
    clusterEnd = Math.max(clusterEnd, minutesOf(item.end));
    cluster.push({ id: item.id, lane });
  }
  close();

  return result;
}

export function appointmentTitle(item: AgendaAppointment): string {
  return item.kind === 'commitment' ? (item.description ?? 'Compromisso') : (item.patient_name ?? 'Paciente');
}

const OFF = 'repeating-linear-gradient(135deg,#EEF2F5 0,#EEF2F5 6px,#F7F9FA 6px,#F7F9FA 12px)';
const BLOCK = statusColors.block;
const COMMITMENT = statusColors.commitment;

function Band({ top, height, label, children }: { top: number; height: number; label: string; children?: ReactNode }) {
  return (
    <div
      role="note"
      aria-label={label}
      title={label}
      className="absolute inset-x-1 z-[1] flex items-start gap-1.5 overflow-hidden rounded-lg px-2 py-1 text-xs font-semibold"
      style={{ top, height: Math.max(height - 2, 14), background: BLOCK.bg, color: BLOCK.text }}
    >
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" aria-hidden="true" className="mt-0.5 shrink-0">
        <rect x="5" y="11" width="14" height="10" rx="2" />
        <path d="M8 11V8a4 4 0 0 1 8 0v3" />
      </svg>
      <span className="truncate">{children}</span>
    </div>
  );
}

/**
 * The grid of the agenda (RN-AGE-041, RN-AGE-044): one column per day or per
 * professional, each with its own hours, blocks and holidays. Appointments in
 * any status show; cancelled ones struck through. The highlight dims what does
 * not match the chosen card, without hiding it.
 */
export function AgendaGrid({
  label,
  columns,
  nowMinutes,
  selectedId,
  highlight,
  onPick,
  onPickTime,
  selectedReleased = null,
  onPickReleased,
  alerts = null,
}: {
  label: string;
  columns: GridColumn[];
  /** Minutes since midnight on the clinic's clock, for the line of "now" in today's column. */
  nowMinutes: number;
  selectedId: string | null;
  highlight: (item: AgendaAppointment) => boolean;
  onPick: (item: AgendaAppointment, column: GridColumn) => void;
  /**
   * A click on the empty grid, with the minutes under the pointer (prototype:
   * "clique num horário livre"). The keyboard reaches the same form by the
   * "Novo agendamento" button, so the slots are not buttons of their own.
   */
  onPickTime?: (column: GridColumn, minutes: number) => void;
  /** Key (releasedKey) of the released time open in the waitlist. */
  selectedReleased?: string | null;
  onPickReleased?: (column: GridColumn, slot: ReleasedTime) => void;
  /** Anamnesis alerts by patient (RN-PRO-011, D-076); null without clinical.view. */
  alerts?: Record<string, string[]> | null;
}) {
  const range = gridRange(columns.map((column) => column.day));
  const height = (range.end - range.start) * PX_PER_MINUTE;
  const y = (minutes: number) => (Math.min(Math.max(minutes, range.start), range.end) - range.start) * PX_PER_MINUTE;
  const hours = Array.from({ length: (range.end - range.start) / 60 }, (_, index) => range.start + index * 60);
  const template = `60px repeat(${columns.length}, minmax(150px, 1fr))`;

  return (
    <div className="overflow-x-auto">
      <div role="group" aria-label={label} style={{ minWidth: 60 + columns.length * 150 }}>
        <div className="grid border-b border-border" style={{ gridTemplateColumns: template }}>
          <span aria-hidden="true" />
          {columns.map((column) => (
            <div key={column.key} className={`flex min-h-[60px] flex-col items-center justify-center gap-1 border-l border-[#EEF2F5] px-2 py-1.5 text-center ${column.today ? 'bg-[#F2F8F9]' : ''}`}>
              {column.header}
              {column.day.holidays.map((holiday) => (
                <span key={holiday.name} className="rounded-tag bg-warning-soft px-2 text-[11.5px] font-semibold text-warning-strong">
                  {holiday.name}
                  {holiday.blocks_agenda ? ' · fechado' : ''}
                </span>
              ))}
            </div>
          ))}
        </div>
        <div className="grid" style={{ gridTemplateColumns: template }}>
          <div className="relative" style={{ height }} aria-hidden="true">
            {hours.map((minutes) => (
              <span key={minutes} className="absolute right-2 -translate-y-[7px] text-[11.5px] text-text-muted" style={{ top: y(minutes) }}>
                {timeOf(minutes)}
              </span>
            ))}
          </div>
          {columns.map((column) => {
            const { day } = column;
            const closed = !day.working || day.closed || day.hours === null;
            const placed = lanes([...day.appointments, ...day.released.map((slot) => ({ id: `released:${slot.start}`, start: slot.start, end: slot.end }))]);
            const wholeDayBlock = day.blocks.find((block) => block.start === null);

            return (
              <div
                key={column.key}
                data-testid={`grid-column-${column.key}`}
                onClick={(event) => {
                  if (onPickTime === undefined) return;
                  const top = event.currentTarget.getBoundingClientRect().top;
                  onPickTime(column, range.start + (event.clientY - top) / PX_PER_MINUTE);
                }}
                title={onPickTime === undefined || closed ? undefined : 'Clique num horário livre para agendar'}
                className={`relative border-l border-[#EEF2F5] ${onPickTime === undefined || closed ? '' : 'cursor-pointer'} ${column.today ? 'bg-[#FBFDFD]' : 'bg-surface'}`}
                style={{
                  height,
                  backgroundImage: `repeating-linear-gradient(to bottom, #E3EAEE 0, #E3EAEE 1px, transparent 1px, transparent ${HALF_HOUR_PX * 2}px)`,
                }}
              >
                {closed ? (
                  <div className="absolute inset-0" style={{ background: OFF }} title={day.closed ? 'Feriado: agenda fechada' : 'Sem atendimento neste dia'} />
                ) : day.hours === null ? null : (
                  <>
                    <div className="absolute inset-x-0 top-0" style={{ height: y(minutesOf(day.hours.start)), background: OFF }} title="Fora do expediente" />
                    <div className="absolute inset-x-0 bottom-0" style={{ top: y(minutesOf(day.hours.end)), background: OFF }} title="Fora do expediente" />
                  </>
                )}
                {day.weekly_blocks.map((block) => (
                  <Band key={`w${block.start}`} top={y(minutesOf(block.start))} height={y(minutesOf(block.end)) - y(minutesOf(block.start))} label={`${column.context}, bloqueio semanal das ${block.start} às ${block.end}`}>
                    Bloqueio semanal
                  </Band>
                ))}
                {day.blocks.map((block) =>
                  block === wholeDayBlock || block.start === null || block.end === null ? (
                    <Band key={block.id} top={0} height={height} label={`${column.context}, bloqueado o dia todo${block.reason ? `: ${block.reason}` : ''}`}>
                      {block.reason ?? 'Bloqueado'}
                    </Band>
                  ) : (
                    <Band key={block.id} top={y(minutesOf(block.start))} height={y(minutesOf(block.end)) - y(minutesOf(block.start))} label={`${column.context}, bloqueio das ${block.start} às ${block.end}${block.reason ? `: ${block.reason}` : ''}`}>
                      {block.reason ?? 'Bloqueio'}
                    </Band>
                  ),
                )}
                {column.today && nowMinutes > range.start && nowMinutes < range.end ? (
                  <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 z-[3] h-0.5 bg-danger before:absolute before:-left-1 before:-top-1 before:size-2.5 before:rounded-full before:bg-danger" style={{ top: y(nowMinutes) }} />
                ) : null}
                {day.appointments.map((item) => {
                  const tone = item.kind === 'commitment' ? COMMITMENT : statusColors[STATUS_TONES[item.status]];
                  const on = highlight(item);
                  const selected = item.id === selectedId;
                  const top = y(minutesOf(item.start));
                  const itemHeight = y(minutesOf(item.end)) - top;
                  const lane = placed.get(item.id) ?? { lane: 0, of: 1 };
                  const title = appointmentTitle(item);
                  const status = STATUS_LABELS[item.status];
                  const patientAlerts = item.patient_id === null ? [] : (alerts?.[item.patient_id] ?? []);

                  return (
                    <button
                      key={item.id}
                      type="button"
                      onClick={(event) => {
                        event.stopPropagation();
                        onPick(item, column);
                      }}
                      aria-label={`${title}, ${column.context}, ${item.start} a ${item.end}, ${item.kind === 'commitment' ? `compromisso, ${status}` : status}${patientAlerts.length > 0 ? `, alertas: ${patientAlerts.join(', ')}` : ''}`}
                      title={patientAlerts.length > 0 ? `Alertas: ${patientAlerts.join(' · ')}` : undefined}
                      aria-pressed={selected}
                      className="absolute z-[2] flex flex-col items-start gap-px overflow-hidden rounded-lg border px-2 py-1 text-left hover:brightness-[.97]"
                      style={{
                        top: top + 1,
                        height: Math.max(itemHeight - 2, 16),
                        left: `calc(${(lane.lane / lane.of) * 100}% + 4px)`,
                        width: `calc(${100 / lane.of}% - 8px)`,
                        background: on ? tone.bg : '#F7F9FA',
                        color: on ? tone.text : '#4A5B68',
                        borderColor: selected ? '#0B6E7F' : on ? 'transparent' : '#D9E1E6',
                        boxShadow: selected ? '0 0 0 2px #0B6E7F, 0 6px 16px rgba(11,110,127,.25)' : undefined,
                      }}
                    >
                      <span className={`flex max-w-full items-center gap-1.5 truncate text-xs font-semibold ${item.status === 'cancelled' ? 'line-through' : ''}`}>
                        <span aria-hidden="true" className="size-[7px] shrink-0 rounded-full" style={{ background: on ? tone.mark : '#B9C6CF' }} />
                        <span className="truncate">{title}</span>
                        {patientAlerts.length > 0 ? (
                          <svg data-testid="patient-alert" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#B42318" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className="shrink-0">
                            <path d="M12 3 2 21h20L12 3zM12 10v5M12 18v.5" />
                          </svg>
                        ) : null}
                      </span>
                      {itemHeight >= HALF_HOUR_PX * 1.5 ? (
                        <span aria-hidden="true" className="whitespace-nowrap text-[11px]">
                          {item.start}–{item.end} · {item.kind === 'commitment' ? 'Compromisso' : status}
                        </span>
                      ) : null}
                    </button>
                  );
                })}
                {onPickReleased === undefined
                  ? null
                  : day.released.map((slot) => {
                      const top = y(minutesOf(slot.start));
                      const slotHeight = y(minutesOf(slot.end)) - top;
                      const lane = placed.get(`released:${slot.start}`) ?? { lane: 0, of: 1 };
                      const key = releasedKey(column.key, slot);

                      return (
                        <button
                          key={key}
                          type="button"
                          aria-pressed={selectedReleased === key}
                          aria-label={`${column.context}, horário liberado das ${slot.start} às ${slot.end}, ${waitlistText(slot.waitlist)}`}
                          onClick={(event) => {
                            event.stopPropagation();
                            onPickReleased(column, slot);
                          }}
                          className={`absolute z-[2] flex flex-col items-start justify-center gap-px overflow-hidden rounded-lg border-2 border-dashed border-primary px-2 py-1 text-left text-xs font-semibold text-primary-strong ${selectedReleased === key ? 'bg-primary-soft shadow-[0_0_0_2px_#0B6E7F]' : 'bg-[#F2F8F9]'}`}
                          style={{ top: top + 1, height: Math.max(slotHeight - 2, 16), left: `calc(${(lane.lane / lane.of) * 100}% + 4px)`, width: `calc(${100 / lane.of}% - 8px)` }}
                        >
                          <span className="max-w-full truncate">
                            Horário liberado · {slot.start}–{slot.end}
                          </span>
                          {slotHeight >= HALF_HOUR_PX * 1.5 ? (
                            <span aria-hidden="true" className="max-w-full truncate text-[11.5px] font-medium">
                              {waitlistText(slot.waitlist).replace(/^./, (letter) => letter.toUpperCase())}
                            </span>
                          ) : null}
                        </button>
                      );
                    })}
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}

/** The legend under the grid: the status always written, never only the color. */
export function AgendaLegend() {
  const items: { label: string; mark: string }[] = [
    ...(['scheduled', 'confirmed', 'attended', 'missed', 'cancelled'] as const).map((status) => ({ label: STATUS_LABELS[status], mark: statusColors[STATUS_TONES[status]].mark })),
    { label: 'Compromisso', mark: COMMITMENT.mark },
    { label: 'Bloqueio', mark: BLOCK.mark },
  ];

  return (
    <div className="flex flex-wrap gap-x-3.5 gap-y-1.5 border-t border-[#EEF2F5] bg-[#FAFCFD] px-4 py-3 text-xs text-text-muted">
      {items.map((item) => (
        <span key={item.label} className="inline-flex items-center gap-1.5">
          <span aria-hidden="true" className="size-2 rounded-full" style={{ background: item.mark }} />
          {item.label}
        </span>
      ))}
      <span className="inline-flex items-center gap-1.5">
        <span aria-hidden="true" className="h-2.5 w-3.5 rounded-[3px] border border-border" style={{ background: OFF }} />
        Fora do expediente
      </span>
      <span className="inline-flex items-center gap-1.5">
        <span aria-hidden="true" className="h-0.5 w-3.5 bg-danger" />
        Agora
      </span>
    </div>
  );
}

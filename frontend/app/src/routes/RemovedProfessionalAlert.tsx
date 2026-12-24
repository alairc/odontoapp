import type { FoundAppointment } from '@odontoapp/api-client';
import { Button, ErrorBox, Modal } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { AGENDA_KEY, longDate, STATUS_LABELS } from '../agenda';
import { useApi } from '../api';
import { appointmentTitle } from './AgendaGrid';
import { errorText } from './PatientsPage';

/**
 * The future active appointments of professionals who left the clinic
 * (RN-AGE-047, D-065, T-187), at the top of the agenda: nothing was cancelled
 * by itself. The reception books with another professional and cancels here;
 * a cancelled one leaves the list.
 */
export function RemovedProfessionalAlert({ canManage, onBookElsewhere, onMessage }: { canManage: boolean; onBookElsewhere: (item: FoundAppointment) => void; onMessage: (message: string) => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [cancelling, setCancelling] = useState<FoundAppointment | null>(null);
  const removed = useQuery({
    queryKey: [...AGENDA_KEY, 'removed-professionals'],
    queryFn: async () => {
      const { data } = await api.GET('/removed-professional-appointments');
      if (data === undefined) throw new Error('Resposta vazia dos agendamentos de profissional removido.');

      return data.data;
    },
  });
  const cancel = useMutation({
    mutationFn: async (item: FoundAppointment) => {
      await api.PUT('/appointments/{appointment}/status', { params: { path: { appointment: item.id } }, body: { version: item.version, status: 'cancelled' } });
    },
    onSuccess: async (_, item) => {
      setCancelling(null);
      onMessage(`Agendamento de ${appointmentTitle(item)} em ${longDate(item.date)}, ${item.start}, cancelado.`);
      await queryClient.invalidateQueries({ queryKey: AGENDA_KEY });
    },
  });

  const groups = removed.data ?? [];
  if (groups.length === 0) return null;
  const total = groups.reduce((sum, group) => sum + group.appointments.length, 0);

  return (
    <section aria-label="Agendamentos de profissional removido" className="flex flex-col gap-3 rounded-[14px] border border-warning-soft bg-warning-soft px-[18px] py-3.5 text-warning-strong">
      <div className="flex flex-col gap-0.5">
        <h2 className="m-0 text-[15px] font-semibold">{total === 1 ? '1 agendamento de profissional que saiu da clínica' : `${total} agendamentos de profissional que saiu da clínica`}</h2>
        <span className="text-[13px]">Eles continuam marcados. Agende com outro profissional e cancele aqui, ou só cancele.</span>
      </div>
      {groups.map((group) => (
        <div key={group.professional_id} className="flex flex-col gap-1.5">
          <h3 className="m-0 text-[13px] font-semibold">{group.professional_name || 'Profissional removido'}</h3>
          <ul aria-label={`Agendamentos de ${group.professional_name || 'profissional removido'}`} className="m-0 flex list-none flex-col gap-1.5 p-0">
            {group.appointments.map((item) => (
              <li key={item.id} className="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-[10px] border border-[#E3EAEE] bg-surface px-3 py-2 text-[13px] text-text">
                <span className="font-semibold">
                  {longDate(item.date)}, {item.start}–{item.end}
                </span>
                <span className="min-w-0 flex-1">
                  {appointmentTitle(item)} ({STATUS_LABELS[item.status]})
                </span>
                {canManage ? (
                  <span className="flex flex-wrap gap-2">
                    <Button variant="secondary" aria-label={`Agendar ${appointmentTitle(item)} com outro profissional`} onClick={() => onBookElsewhere(item)}>
                      Agendar com outro profissional
                    </Button>
                    <Button variant="secondary" aria-label={`Cancelar o agendamento de ${appointmentTitle(item)}`} onClick={() => setCancelling(item)}>
                      Cancelar
                    </Button>
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
        </div>
      ))}
      {cancelling ? (
        <Modal
          alert
          title="Cancelar este agendamento?"
          onClose={() => setCancelling(null)}
          actions={
            <>
              <Button variant="secondary" onClick={() => setCancelling(null)}>
                Manter
              </Button>
              <Button variant="danger" busy={cancel.isPending} onClick={() => cancel.mutate(cancelling)}>
                Cancelar agendamento
              </Button>
            </>
          }
        >
          <div className="flex flex-col gap-3 text-sm">
            <p className="m-0">
              {appointmentTitle(cancelling)} · {longDate(cancelling.date)}, {cancelling.start}–{cancelling.end}. O horário fica no histórico como Cancelado.
            </p>
            {cancel.isError ? <ErrorBox title={errorText(cancel.error)} /> : null}
          </div>
        </Modal>
      ) : null}
    </section>
  );
}

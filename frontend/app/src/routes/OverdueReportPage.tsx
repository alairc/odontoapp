import type { OverdueReport } from '@odontoapp/api-client';
import { ErrorBox, Notice } from '@odontoapp/ui';
import { Link, useSearch } from '@tanstack/react-router';
import { Fragment, useId, useState } from 'react';
import { shortDate } from '../agenda';
import { brl } from '../catalog';
import { formatPhone } from '../patients';
import { formOf, methodText, newRun, NO_PROFESSIONAL, overdueQuery, reportQuery, REPORTS_PATH, startForm, type OverdueSearch, type ReportRun } from '../reports';
import { errorText } from './PatientsPage';
import { ReportPanel, TD, TH, useReportsContext, type ReportsContext } from './reportParts';

/** Who owes, line by line (prototype RelInadimplentes): the masked CPF, the installments and the subtotal of who has more than one plan. */
function OverdueTable({ report }: { report: OverdueReport }) {
  const [open, setOpen] = useState<string | null>(null);
  const baseId = useId();
  const { data, totals } = report;

  return (
    <table aria-label="Inadimplentes" className="w-full min-w-[980px] border-separate border-spacing-0 text-sm">
      <thead>
        <tr>
          {['Paciente', 'CPF', 'Celular', 'Tabela', 'Responsável', 'Plano'].map((label) => (
            <th key={label} scope="col" className={`${TH} text-left`}>
              {label}
            </th>
          ))}
          <th scope="col" className={`${TH} text-right`}>
            Vencido
          </th>
          <th scope="col" className={`${TH} text-left`}>
            Detalhe
          </th>
        </tr>
      </thead>
      <tbody>
        {data.map((line, index) => {
          const name = line.patient.name ?? '—';
          const shown = open === line.plan.id;
          const detailId = `${baseId}-${line.plan.id}`;
          const lastOfPatient = data[index + 1]?.patient.id !== line.patient.id;
          // The subtotal is of all the patient's plans, even one left on another page.
          const subtotal = lastOfPatient && line.patient.overdue_cents !== line.overdue_cents;

          return (
            <Fragment key={line.plan.id}>
              <tr className="hover:bg-[#F7FBFC]">
                <th scope="row" className={`${TD} text-left font-medium`}>
                  {name}
                </th>
                <td className={`${TD} whitespace-nowrap`}>{line.patient.masked_cpf ?? '—'}</td>
                <td className={`${TD} whitespace-nowrap`}>{formatPhone(line.patient.mobile) || '—'}</td>
                <td className={TD}>{line.price_table.name ?? '—'}</td>
                <td className={TD}>{line.responsible.name ?? NO_PROFESSIONAL}</td>
                <td className={`${TD} whitespace-nowrap`}>#{line.plan.number}</td>
                <td className={`${TD} whitespace-nowrap text-right font-semibold tabular-nums`}>{brl(line.overdue_cents)}</td>
                <td className={`${TD} whitespace-nowrap`}>
                  <button
                    type="button"
                    aria-expanded={shown}
                    aria-controls={shown ? detailId : undefined}
                    aria-label={`${shown ? 'Ocultar' : 'Ver'} parcelas do plano #${line.plan.number} de ${name}`}
                    onClick={() => setOpen(shown ? null : line.plan.id)}
                    className="border-0 bg-transparent p-0 text-[13px] font-medium text-primary hover:text-primary-strong"
                  >
                    {shown ? 'Ocultar parcelas' : 'Ver parcelas'}
                  </button>
                </td>
              </tr>
              {shown ? (
                <tr id={detailId}>
                  <td colSpan={8} className="border-b border-[#EEF2F5] bg-[#FAFCFD] px-3 py-3">
                    <table aria-label={`Parcelas vencidas do plano #${line.plan.number}`} className="w-full border-separate border-spacing-0 rounded-lg border border-border bg-surface text-[13px]">
                      <thead>
                        <tr>
                          {['Parcela', 'Vencimento', 'Dias em atraso', 'Forma prevista'].map((label) => (
                            <th key={label} scope="col" className={`${TH} text-left`}>
                              {label}
                            </th>
                          ))}
                          <th scope="col" className={`${TH} text-right`}>
                            Falta pagar
                          </th>
                        </tr>
                      </thead>
                      <tbody className="[&>tr:last-child>*]:border-b-0">
                        {line.installments.map((installment) => (
                          <tr key={installment.number}>
                            <td className={TD}>{installment.number}</td>
                            <td className={TD}>{shortDate(installment.due_date)}</td>
                            <td className={TD}>{installment.days_overdue}</td>
                            <td className={TD}>{methodText(installment.payment_method)}</td>
                            <td className={`${TD} text-right tabular-nums`}>{brl(installment.balance_cents)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </td>
                </tr>
              ) : null}
              {subtotal ? (
                <tr className="bg-[#FAFCFD] text-[13px]">
                  <td colSpan={6} className={`${TD} text-text-muted`}>
                    Total de {name}, somando todos os planos
                  </td>
                  <td className={`${TD} whitespace-nowrap text-right font-semibold tabular-nums`}>{brl(line.patient.overdue_cents)}</td>
                  <td className={TD} />
                </tr>
              ) : null}
            </Fragment>
          );
        })}
      </tbody>
      <tfoot>
        <tr className="bg-[#FAFCFD] font-semibold">
          <td colSpan={6} className="px-3 py-2.5">
            Total do relatório
          </td>
          <td className="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">{brl(totals.cents)}</td>
          <td />
        </tr>
      </tfoot>
    </table>
  );
}

function Complete({ context }: { context: ReportsContext }) {
  // The link only chooses how the report opens; its generation keeps the audit from counting it twice (T-315).
  const link = useSearch({ strict: false }) as OverdueSearch;
  const linked = overdueQuery(link);
  const start = startForm('overdue', context.own);
  const [form, setForm] = useState(() => (linked === null ? start : formOf(linked, start)));
  const [run, setRun] = useState<ReportRun | null>(() => (linked === null ? null : newRun('overdue', linked, link.geracao ?? null)));

  return (
    <ReportPanel
      titled
      report="overdue"
      form={form}
      onForm={setForm}
      run={run}
      onRun={setRun}
      onGenerate={() => setRun(newRun('overdue', reportQuery('overdue', form, context.today)))}
      onClear={() => {
        setForm(start);
        setRun(null);
      }}
      context={context}
      table={(result) => (result.report === 'overdue' ? <OverdueTable report={result.page} /> : null)}
    />
  );
}

/** Who owes, with the installments of each plan (RN-REL-020; prototype RelInadimplentes). */
export function OverdueReportPage() {
  const { context, error } = useReportsContext();
  const allowed = context?.available.some((report) => report.key === 'overdue') ?? false;

  return (
    <div className="flex w-full max-w-[1280px] flex-col gap-5">
      <nav aria-label="Você está em" className="text-[13px] text-text-muted">
        <Link to={REPORTS_PATH}>Relatórios</Link> › Inadimplentes · relatório completo
      </nav>
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Inadimplentes</h1>
        <span className="text-sm text-text-muted">Pacientes com parcela não quitada e vencida antes de hoje{context === undefined ? '' : `, ${shortDate(context.today)}`}.</span>
      </div>
      {context === undefined ? (
        error ? (
          <ErrorBox title={errorText(error)} />
        ) : (
          <p role="status" className="m-0 text-text-muted">
            Carregando…
          </p>
        )
      ) : allowed ? (
        <Complete context={context} />
      ) : (
        <Notice>Seu usuário não tem permissão para ver este relatório. Quem gerencia os usuários da clínica pode liberar.</Notice>
      )}
    </div>
  );
}

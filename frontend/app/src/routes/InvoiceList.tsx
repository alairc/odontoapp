import type { ClinicInvoice } from '@odontoapp/api-client';
import { ErrorBox, Tag } from '@odontoapp/ui';
import { brl } from '../catalog';
import { formatDate } from '../patients';
import { invoiceTag, isUnpaid, useFiscalNoteDownload } from '../subscription';
import { errorText } from './PatientsPage';

/** The invoices with their situation and the files of the fiscal note (RN-ASS-057, RN-ASS-062, RN-ASS-072). */
export function InvoiceList({ invoices, labelledBy }: { invoices: readonly ClinicInvoice[]; labelledBy: string }) {
  const download = useFiscalNoteDownload();

  return (
    <>
      <ul aria-labelledby={labelledBy} className="m-0 list-none p-0">
        {invoices.map((invoice) => {
          const tag = invoiceTag(invoice);
          const note = invoice.fiscal_note;

          return (
            <li key={invoice.invoice_id} className="flex flex-wrap items-center gap-x-5 gap-y-2 border-b border-[#EEF2F5] px-[22px] py-3.5 last:border-b-0">
              <span className="flex min-w-0 flex-[1_1_220px] flex-col gap-0.5">
                <b className="text-[15px]">Fatura nº {invoice.number}</b>
                <span className="text-[13px] text-text-muted">
                  Competência {formatDate(invoice.period_starts_on)} a {formatDate(invoice.period_ends_on)}
                  {isUnpaid(invoice) ? ` · ${invoice.days_overdue > 0 ? 'venceu' : 'vence'} em ${formatDate(invoice.due_on)}` : ''}
                </span>
                {note === null ? null : (
                  <span className="flex flex-wrap items-center gap-x-3 text-[13px] text-text-muted">
                    Nota fiscal nº {note.number}
                    {note.files.map((kind) => (
                      <button
                        key={kind}
                        type="button"
                        disabled={download.isPending}
                        onClick={() => download.mutate({ invoiceId: invoice.invoice_id, kind })}
                        aria-label={`Baixar ${kind.toUpperCase()} da nota fiscal nº ${note.number}`}
                        className="min-h-11 font-medium text-primary hover:text-primary-strong wide:min-h-0"
                      >
                        Baixar {kind.toUpperCase()}
                      </button>
                    ))}
                  </span>
                )}
              </span>
              <Tag tone={tag.tone}>{tag.text}</Tag>
              <b className="ml-auto whitespace-nowrap text-[15px] tabular-nums">{brl(invoice.amount_cents)}</b>
            </li>
          );
        })}
      </ul>
      {download.isError ? (
        <div className="px-[22px] pb-4">
          <ErrorBox title={errorText(download.error)} />
        </div>
      ) : null}
    </>
  );
}

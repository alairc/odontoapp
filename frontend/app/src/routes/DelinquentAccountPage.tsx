import { Button, Card, ErrorBox, Tag } from '@odontoapp/ui';
import { Navigate } from '@tanstack/react-router';
import type { ReactNode } from 'react';
import { useCurrentUser, useLogout } from '../currentUser';
import { isUnpaid, useInvoices, useSubscriptionStatus } from '../subscription';
import { Brand, Icon } from './brand';
import { InvoiceList } from './InvoiceList';
import { errorText } from './PatientsPage';

const LOCK_ICON = 'M7 11h10a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2zM8 11V8a4 4 0 0 1 8 0v3';
const CHECK_ICON = 'm5 12 5 5 9-10';
const REASSURANCES = ['Os dados da clínica estão guardados e nada foi apagado.', 'Os links de anamnese enviados aos pacientes continuam funcionando.'];

function Step({ number, title, children }: { number: number; title: string; children: ReactNode }) {
  return (
    <li className="flex items-start gap-3">
      <span aria-hidden="true" className="flex size-[26px] shrink-0 items-center justify-center rounded-full bg-primary-soft text-[13px] font-bold text-primary-strong">
        {number}
      </span>
      <span className="flex min-w-0 flex-col gap-1 text-sm">
        <b>{title}</b>
        <span className="whitespace-pre-line break-words leading-relaxed text-neutral-strong">{children}</span>
      </span>
    </li>
  );
}

/** What is owed and how to pay, for the titular and who has reports.financial (RN-ASS-063). */
function Regularize({ instructions, supportEmail }: { instructions: string | null; supportEmail: string | null }) {
  const invoices = useInvoices(true);
  const unpaid = (invoices.data ?? []).filter(isUnpaid);

  return (
    <>
      <Card aria-labelledby="ina-faturas" className="overflow-hidden">
        <div className="flex items-center justify-between gap-3 border-b border-[#EEF2F5] px-[22px] py-4">
          <h2 id="ina-faturas" className="m-0 text-[17px] font-semibold">
            Faturas em aberto
          </h2>
          {invoices.data ? <span className="text-[13px] text-text-muted">{unpaid.length === 1 ? '1 fatura' : `${unpaid.length} faturas`}</span> : null}
        </div>
        {invoices.isError ? (
          <div className="p-4">
            <ErrorBox title={errorText(invoices.error)} />
          </div>
        ) : invoices.data === undefined ? (
          <p role="status" className="m-0 px-[22px] py-5 text-sm text-text-muted">
            Carregando…
          </p>
        ) : (
          <InvoiceList invoices={unpaid} labelledBy="ina-faturas" />
        )}
      </Card>

      <Card aria-labelledby="ina-pagar">
        <h2 id="ina-pagar" className="m-0 border-b border-[#EEF2F5] px-[22px] py-4 text-[17px] font-semibold">
          Como regularizar
        </h2>
        <ol className="m-0 flex list-none flex-col gap-4 px-[22px] py-[18px]">
          <Step number={1} title="Pague a fatura em atraso">
            {instructions ?? 'As instruções de pagamento estão no e-mail da fatura.'}
          </Step>
          <Step number={2} title="Avise que pagou ou tire dúvidas">
            {supportEmail === null ? (
              'Responda ao e-mail da fatura.'
            ) : (
              <>
                Pelo e-mail{' '}
                <a href={`mailto:${supportEmail}`} className="font-semibold text-primary">
                  {supportEmail}
                </a>
                .
              </>
            )}
          </Step>
          <Step number={3} title="O acesso volta na hora">
            Assim que o pagamento for registrado pela nossa equipe.
          </Step>
        </ol>
      </Card>
    </>
  );
}

/**
 * The only screen of a delinquent account (RN-ASS-062, Inadimplencia
 * prototype). It asks the situation again when it opens and when the user
 * comes back to the tab: paid, the application opens (RN-ASS-065).
 */
export function DelinquentAccountPage() {
  const me = useCurrentUser();
  const status = useSubscriptionStatus({ onFocus: true });
  const logout = useLogout();
  const account = status.data;

  // An answer kept from before the block does not decide: only a fresh one.
  if (account !== undefined && !status.isFetching && !status.isError && account.status !== 'delinquent') {
    return <Navigate to="/" replace />;
  }

  return (
    <div className="flex min-h-screen flex-col">
      <header className="on-dark bg-gradient-dark flex flex-wrap items-center gap-3 px-4 py-4 text-surface wide:px-8">
        <Brand size="md" />
        {me.data ? <span className="text-sm text-on-dark">· {me.data.user.clinic.name}</span> : null}
        <button type="button" disabled={logout.isPending} onClick={() => logout.mutate()} className="ml-auto min-h-11 px-2 text-sm font-semibold text-surface underline">
          Sair
        </button>
      </header>
      <main className="mx-auto flex w-full max-w-[900px] flex-col gap-5 px-4 py-6 wide:px-6 wide:py-10">
        {account?.status === 'delinquent' ? (
          <>
            <section className="flex flex-col items-start gap-[18px] rounded-card border border-[#F3D9C4] bg-[linear-gradient(135deg,#FFF8F2_0%,#FFFFFF_65%)] px-5 py-6 shadow-soft wide:flex-row wide:px-7">
              <span className="flex size-14 shrink-0 items-center justify-center rounded-card bg-[#FDEFE3] text-[#8F420A]">
                <Icon path={LOCK_ICON} size={28} />
              </span>
              <div className="flex flex-col items-start gap-2.5">
                <Tag tone="warning">Acesso bloqueado</Tag>
                <h1 className="m-0 text-[28px] font-bold leading-tight">Acesso bloqueado por pendência financeira</h1>
                <p className="m-0 text-[15px] leading-relaxed text-neutral-strong">A assinatura da clínica tem fatura vencida há mais de 10 dias.</p>
                <ul className="m-0 flex list-none flex-col gap-1.5 p-0 text-sm text-neutral-strong">
                  {REASSURANCES.map((text) => (
                    <li key={text} className="flex items-center gap-2">
                      <span className="shrink-0 text-primary">
                        <Icon path={CHECK_ICON} size={16} />
                      </span>
                      {text}
                    </li>
                  ))}
                </ul>
              </div>
            </section>
            {account.sees_invoices ? (
              <Regularize instructions={account.payment_instructions} supportEmail={account.support_email} />
            ) : (
              <Card aria-labelledby="ina-titular" className="flex flex-col gap-1.5 p-[22px]">
                <h2 id="ina-titular" className="m-0 text-[17px] font-semibold">
                  Fale com o titular da conta
                </h2>
                <p className="m-0 text-sm leading-relaxed text-neutral-strong">Só o titular e quem cuida do financeiro da clínica veem as faturas. Avise o titular da conta para regularizar.</p>
              </Card>
            )}
          </>
        ) : status.isError ? (
          <div className="flex flex-col items-start gap-3">
            <div className="w-full">
              <ErrorBox title={errorText(status.error)} />
            </div>
            <Button variant="secondary" busy={status.isFetching} onClick={() => void status.refetch()}>
              Tentar de novo
            </Button>
          </div>
        ) : (
          <p role="status" className="m-0 text-text-muted">
            Carregando…
          </p>
        )}
      </main>
    </div>
  );
}

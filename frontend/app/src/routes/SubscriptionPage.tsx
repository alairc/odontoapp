import type { ClinicSubscription, PlanChange, PlanUsage, SubscriptionStatus } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Modal, Notice, Tag, type Tone } from '@odontoapp/ui';
import { useId, useState, type ReactNode } from 'react';
import { useCurrentUser } from '../currentUser';
import { formatBytes } from '../files';
import { formatDate, formatInstant } from '../patients';
import { daysText, planLimits, priceText, useInvoices, usePlanChanges, usePlanUsage, useRequestPlanChange, useSitePlans, useSubscription, useSubscriptionStatus } from '../subscription';
import { Icon } from './brand';
import { Contractor, useClinic } from './ClinicDataPage';
import { InvoiceList } from './InvoiceList';
import { errorText } from './PatientsPage';

/** Child path under /configuracoes. */
export const SUBSCRIPTION_CHILD_PATH = '/assinatura' as const;

const CARD_ICON = 'M3 7h18v12H3zM3 11h18M7 15h4';

const CHANGE_STATUS: Record<PlanChange['status'], { tone: Tone; text: string }> = {
  open: { tone: 'warning', text: 'Aguardando nossa equipe' },
  confirmed: { tone: 'success', text: 'Confirmado' },
  rejected: { tone: 'danger', text: 'Recusado' },
  replaced: { tone: 'neutral', text: 'Trocado por outro pedido' },
};

function CardHead({ id, title }: { id: string; title: string }) {
  return (
    <h2 id={id} className="m-0 border-b border-[#EEF2F5] px-[22px] py-4 text-[17px] font-semibold">
      {title}
    </h2>
  );
}

/** What a section shows while its answer does not come, or when it fails. */
function Waiting({ error }: { error: unknown }) {
  return (
    <div className="px-[22px] py-5">
      {error ? (
        <ErrorBox title={errorText(error)} />
      ) : (
        <p role="status" className="m-0 text-sm text-text-muted">
          Carregando…
        </p>
      )}
    </div>
  );
}

function Fact({ term, children }: { term: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5 border-b border-[#EEF2F5] px-6 py-4 last:border-b-0 wide:flex-[1_1_200px] wide:border-b-0 wide:border-r wide:last:border-r-0">
      <dt className="text-xs text-text-muted">{term}</dt>
      <dd className="m-0 text-xl font-bold tabular-nums">{children}</dd>
    </div>
  );
}

function situation(status: SubscriptionStatus): { tone: Tone; text: string } {
  if (status.overdue !== null) return { tone: 'warning', text: 'Fatura vencida' };

  return status.trial === null ? { tone: 'success', text: 'Ativa' } : { tone: 'primary', text: 'Período de teste' };
}

/** The plan hired, the trial and the next invoice (RN-ASS-042, RN-ASS-072). */
function PlanCard({ plan, status, onChange }: { plan: ClinicSubscription | null; status: SubscriptionStatus; onChange: () => void }) {
  if (plan === null) {
    return <Notice tone="neutral">Esta conta ainda não tem um plano definido. A nossa equipe vai entrar em contato; até lá, tudo continua funcionando.</Notice>;
  }

  const tag = situation(status);
  const { trial } = status;

  return (
    <Card aria-labelledby="ass-plano" className="overflow-hidden">
      <div className="flex flex-wrap items-center gap-5 bg-[linear-gradient(135deg,#F0F8F9_0%,#FFFFFF_70%)] px-6 py-[22px]">
        <span className="flex size-[52px] shrink-0 items-center justify-center rounded-[14px] bg-primary text-surface">
          <Icon path={CARD_ICON} size={26} />
        </span>
        <div className="flex flex-[1_1_260px] flex-col gap-1">
          <div className="flex flex-wrap items-center gap-2.5">
            <h2 id="ass-plano" className="m-0 text-[22px] font-bold">
              {plan.plan_name}
            </h2>
            <Tag tone={tag.tone}>{tag.text}</Tag>
          </div>
          <span className="text-[15px] text-neutral-strong">{priceText(plan.price_cents, plan.billing_period)}</span>
          {plan.new_price === null ? null : (
            <span className="text-[13px] text-warning-strong">
              {priceText(plan.new_price.price_cents, plan.billing_period)} nas faturas emitidas a partir de {formatDate(plan.new_price.from)}
            </span>
          )}
        </div>
        <div className="flex flex-col gap-1.5 wide:items-end">
          <Button variant="secondary" onClick={onChange}>
            Pedir troca de plano
          </Button>
          <span className="max-w-[300px] text-xs text-text-muted wide:text-right">
            A troca é feita pela nossa equipe. O preço novo vale {plan.billing_period === 'yearly' ? 'na renovação' : 'a partir da próxima fatura'}, sem cobrança proporcional.
          </span>
        </div>
      </div>
      <dl className="m-0 flex flex-col border-t border-[#EEF2F5] wide:flex-row">
        {trial === null ? null : (
          <>
            <Fact term="Faltam no teste">{trial.days_left === 0 ? 'Último dia' : daysText(trial.days_left)}</Fact>
            <Fact term="O teste termina em">{formatDate(trial.ends_on)}</Fact>
          </>
        )}
        <Fact term={trial === null ? 'Próxima fatura' : 'Primeira fatura'}>{formatDate(plan.next_invoice_on)}</Fact>
      </dl>
    </Card>
  );
}

/** One limit (RN-ASS-012): "3 de 5", the bar and the notice above 80%. */
function Meter({ label, used, limit, format = String, near, hint }: { label: string; used: number; limit: number | null; format?: (value: number) => string; near: boolean; hint?: string }) {
  const text = limit === null ? `${format(used)}, sem limite` : `${format(used)} de ${format(limit)}`;
  const full = limit !== null && used >= limit;

  return (
    <div role="group" aria-label={label} className="flex flex-col gap-2 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span>{label}</span>
        <span className="flex items-center gap-2">
          {full ? <Tag tone="warning">Limite atingido</Tag> : near ? <Tag tone="warning">Acima de 80%</Tag> : null}
          <b>{text}</b>
        </span>
      </div>
      {limit === null ? null : (
        <span aria-hidden="true" className="block h-2.5 overflow-hidden rounded-full bg-[#EEF2F5]">
          <span className={`block h-full rounded-full ${near || full ? 'bg-[#D9731F]' : 'bg-primary'}`} style={{ width: `${Math.min(100, limit === 0 ? 100 : Math.round((used / limit) * 100))}%` }} />
        </span>
      )}
      {hint ? <span className="text-[12.5px] text-text-muted">{hint}</span> : null}
    </div>
  );
}

function Usage({ usage }: { usage: PlanUsage }) {
  const { professionals, users, exam_storage: storage } = usage;

  return (
    <div className="flex flex-col gap-[18px] px-[22px] py-[18px]">
      <Meter label="Dentistas" used={professionals.used} limit={professionals.limit} near={professionals.near_limit} />
      <Meter label="Usuários" used={users.used} limit={users.limit} near={users.near_limit} hint="Convites pendentes contam no limite." />
      <Meter label="Armazenamento de exames" used={storage.used_bytes} limit={storage.limit_bytes} format={formatBytes} near={storage.near_limit} />
      <Notice tone="neutral">Atingir um limite não apaga nada: só impede novos acréscimos.</Notice>
    </div>
  );
}

/** The titular chooses one of the plans of the site; nothing changes until the team confirms (RN-ASS-070, RN-ASS-071). */
function ChangePlanDialog({ current, hasOpen, onClose, onDone }: { current: string; hasOpen: boolean; onClose: () => void; onDone: () => void }) {
  const plans = useSitePlans();
  const request = useRequestPlanChange(onDone);
  const [chosen, setChosen] = useState<string | null>(null);
  const name = useId();
  const others = (plans.data ?? []).filter((plan) => plan.plan_id !== current);

  return (
    <Modal
      title="Pedir troca de plano"
      subtitle="Nada muda até a nossa equipe confirmar."
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancelar
          </Button>
          <Button
            disabled={chosen === null}
            busy={request.isPending}
            onClick={() => {
              if (chosen !== null) request.mutate(chosen);
            }}
          >
            Enviar pedido
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        {hasOpen ? <Notice tone="neutral">Você já tem um pedido em aberto. Este novo pedido fica no lugar dele.</Notice> : null}
        {plans.data === undefined ? (
          <Waiting error={plans.error} />
        ) : others.length === 0 ? (
          <p className="m-0">Não há outro plano disponível no momento.</p>
        ) : (
          <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
            <legend className="mb-2 p-0 font-medium">Escolha o novo plano</legend>
            {others.map((plan) => (
              <label key={plan.plan_id} className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 ${chosen === plan.plan_id ? 'border-primary bg-primary-soft' : 'border-border'}`}>
                <input type="radio" name={name} value={plan.plan_id} checked={chosen === plan.plan_id} onChange={() => setChosen(plan.plan_id)} className="mt-1 size-4 accent-primary" />
                <span className="flex flex-col gap-0.5">
                  <span className="flex flex-wrap gap-x-2 text-text">
                    <b>{plan.name}</b>
                    <span>{priceText(plan.price_cents, plan.billing_period)}</span>
                  </span>
                  <span className="text-[13px]">{planLimits(plan)}</span>
                </span>
              </label>
            ))}
          </fieldset>
        )}
        {request.isError ? <ErrorBox title={errorText(request.error)} /> : null}
      </div>
    </Modal>
  );
}

function Changes({ changes, timeZone }: { changes: readonly PlanChange[]; timeZone: string }) {
  return (
    <Card aria-labelledby="ass-trocas" className="overflow-hidden">
      <CardHead id="ass-trocas" title="Pedidos de troca de plano" />
      <ul aria-labelledby="ass-trocas" className="m-0 list-none p-0">
        {changes.map((change) => (
          <li key={change.request_id} className="flex flex-wrap items-center gap-x-5 gap-y-2 border-b border-[#EEF2F5] px-[22px] py-3.5 last:border-b-0">
            <span className="flex min-w-0 flex-[1_1_220px] flex-col gap-0.5">
              <b className="text-[15px]">{change.plan_name}</b>
              <span className="text-[13px] text-text-muted">
                {priceText(change.price_cents, change.billing_period)} · pedido em {formatInstant(change.requested_at, timeZone)}
              </span>
            </span>
            <Tag tone={CHANGE_STATUS[change.status].tone}>{CHANGE_STATUS[change.status].text}</Tag>
          </li>
        ))}
      </ul>
    </Card>
  );
}

/** The subscription of the clinic, for the titular (RN-ASS-072, Assinatura prototype). */
export function SubscriptionPage() {
  const me = useCurrentUser();
  const titular = me.data?.user.titular === true;
  const status = useSubscriptionStatus();
  const plan = useSubscription(titular);
  const usage = usePlanUsage(titular);
  const invoices = useInvoices(titular);
  const changes = usePlanChanges(titular);
  const clinic = useClinic();
  const [asking, setAsking] = useState(false);
  const [asked, setAsked] = useState(false);

  return (
    <div className="flex w-full max-w-[1180px] flex-col gap-5">
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Assinatura da clínica</h1>
        <span className="text-sm text-text-muted">Visível só para o titular da conta.</span>
      </div>

      {me.data === undefined ? null : !titular ? (
        <Notice tone="neutral">Só o titular da conta vê a assinatura.</Notice>
      ) : (
        <>
          {asked ? (
            <Notice tone="success" live>
              Pedido enviado. Nada muda até a nossa equipe confirmar a troca.
            </Notice>
          ) : null}

          {plan.data === undefined || status.data === undefined ? (
            <Card aria-label="Plano">
              <Waiting error={plan.error ?? status.error} />
            </Card>
          ) : (
            <PlanCard
              plan={plan.data}
              status={status.data}
              onChange={() => {
                setAsked(false);
                setAsking(true);
              }}
            />
          )}

          <div className="grid items-start gap-5 wide:grid-cols-2">
            <Card aria-labelledby="ass-uso">
              <CardHead id="ass-uso" title="Uso dos limites" />
              {usage.data === undefined ? <Waiting error={usage.error} /> : <Usage usage={usage.data} />}
            </Card>

            <Card aria-labelledby="ass-faturas" className="overflow-hidden">
              <CardHead id="ass-faturas" title="Faturas" />
              {invoices.data === undefined ? (
                <Waiting error={invoices.error} />
              ) : invoices.data.length === 0 ? (
                <div className="flex flex-col items-center gap-1 px-5 py-7 text-center">
                  <b className="text-[15px]">Nenhuma fatura ainda</b>
                  {status.data?.trial ? <span className="text-sm text-text-muted">Durante o teste não há cobrança.</span> : null}
                </div>
              ) : (
                <InvoiceList invoices={invoices.data} labelledBy="ass-faturas" />
              )}
              {status.data?.overdue ? (
                <div className="flex flex-col gap-1 border-t border-[#EEF2F5] px-[22px] py-4 text-sm">
                  <b>Como pagar</b>
                  <span className="whitespace-pre-line break-words text-neutral-strong">{status.data.payment_instructions ?? 'As instruções de pagamento estão no e-mail da fatura.'}</span>
                </div>
              ) : null}
            </Card>
          </div>

          {changes.data === undefined ? changes.isError ? <ErrorBox title={errorText(changes.error)} /> : null : changes.data.length === 0 ? null : <Changes changes={changes.data} timeZone={me.data.timeZone} />}

          {clinic.data === undefined ? clinic.isError ? <ErrorBox title={errorText(clinic.error)} /> : null : <Contractor contractor={clinic.data.contractor} />}

          {asking && plan.data ? (
            <ChangePlanDialog
              current={plan.data.plan_id}
              hasOpen={changes.data?.some((change) => change.status === 'open') === true}
              onClose={() => setAsking(false)}
              onDone={() => {
                setAsking(false);
                setAsked(true);
              }}
            />
          ) : null}
        </>
      )}
    </div>
  );
}

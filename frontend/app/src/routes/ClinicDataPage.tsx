import { isApiError, type ClinicAddress, type ClinicData, type ContractorType } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Notice, SaveBar, type SaveState } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { useApi } from '../api';
import { UF_CODES } from '../brazil';
import { CURRENT_USER_KEY } from '../currentUser';
import { fieldErrors, NETWORK_ERROR } from '../forms';
import { ClinicLogoCard } from './ClinicLogoCard';
import { DocumentPaperCard } from './DocumentPaperCard';
import { ReadingColumn } from './pages';
import { SelectField } from './userParts';

/** Child path under /configuracoes (RN-IAM-007). */
export const CLINIC_DATA_PATH = '/clinica' as const;

const CLINIC_KEY = ['clinic'] as const;

/** GET /clinic, shared with the subscription screen. */
export function useClinic() {
  const api = useApi();

  return useQuery({
    queryKey: CLINIC_KEY,
    queryFn: async () => {
      const { data } = await api.GET('/clinic');

      if (data === undefined) {
        throw new Error('Resposta vazia de /clinic.');
      }

      return data.data;
    },
  });
}

/** The time zones of Brazil; the server takes any valid one (RN-GER-003). */
const TIME_ZONES: { value: string; label: string }[] = [
  { value: 'America/Sao_Paulo', label: 'Horário de Brasília (America/Sao_Paulo)' },
  { value: 'America/Noronha', label: 'Fernando de Noronha (America/Noronha)' },
  { value: 'America/Manaus', label: 'Amazonas (America/Manaus)' },
  { value: 'America/Cuiaba', label: 'Mato Grosso (America/Cuiaba)' },
  { value: 'America/Campo_Grande', label: 'Mato Grosso do Sul (America/Campo_Grande)' },
  { value: 'America/Porto_Velho', label: 'Rondônia (America/Porto_Velho)' },
  { value: 'America/Boa_Vista', label: 'Roraima (America/Boa_Vista)' },
  { value: 'America/Rio_Branco', label: 'Acre (America/Rio_Branco)' },
];

const CONTRACTOR: Record<ContractorType, { label: string; document: string }> = {
  company: { label: 'Pessoa jurídica', document: 'CNPJ' },
  individual: { label: 'Pessoa física', document: 'CPF' },
};

/** CNPJ 00.000.000/0000-00 (letters included, RN-ASS-022) or CPF 000.000.000-00; anything else as it came. */
export function formatDocument(type: ContractorType, document: string): string {
  if (type === 'company' && /^[0-9A-Z]{14}$/i.test(document)) {
    return `${document.slice(0, 2)}.${document.slice(2, 5)}.${document.slice(5, 8)}/${document.slice(8, 12)}-${document.slice(12)}`;
  }

  if (type === 'individual' && /^\d{11}$/.test(document)) {
    return `${document.slice(0, 3)}.${document.slice(3, 6)}.${document.slice(6, 9)}-${document.slice(9)}`;
  }

  return document;
}

/** "Rua Exemplo, 100, sala 12 · Centro · São Paulo/SP · 01000-000" */
export function addressLine(address: ClinicAddress): string {
  const street = [address.street, address.number, address.complement].filter(Boolean).join(', ');

  return `${street} · ${address.district} · ${address.city}/${address.state} · ${address.cep}`;
}

type AddressDraft = Omit<ClinicAddress, 'complement'> & { complement: string };

/** What the titular edits, as text fields hold it. */
interface Draft {
  trade_name: string;
  commercial_phone: string;
  time_zone: string;
  address: AddressDraft;
}

const ADDRESS_KEYS = ['cep', 'street', 'number', 'complement', 'district', 'city', 'state'] as const;

function draftOf(clinic: ClinicData): Draft {
  return {
    trade_name: clinic.trade_name,
    commercial_phone: clinic.commercial_phone,
    time_zone: clinic.time_zone,
    address: { ...clinic.commercial_address, complement: clinic.commercial_address.complement ?? '' },
  };
}

function changesBetween(saved: Draft, draft: Draft): number {
  const own = (['trade_name', 'commercial_phone', 'time_zone'] as const).filter((key) => saved[key] !== draft[key]).length;

  return own + ADDRESS_KEYS.filter((key) => saved.address[key] !== draft.address[key]).length;
}

function SectionHead({ id, title, lead }: { id: string; title: string; lead?: string }) {
  return (
    <div className="flex flex-col gap-0.5">
      <h2 id={id} className="m-0 text-lg font-semibold tracking-[-0.01em]">
        {title}
      </h2>
      {lead ? <span className="text-[13px] leading-normal text-text-muted">{lead}</span> : null}
    </div>
  );
}

function Fact({ term, children }: { term: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-0.5">
      <dt className="text-xs text-text-muted">{term}</dt>
      <dd className="m-0 text-sm">{children}</dd>
    </div>
  );
}

/** The contract of the subscription: read only here; the backoffice changes it (RN-IAM-007, D-044). */
export function Contractor({ contractor }: { contractor: ClinicData['contractor'] }) {
  const kind = CONTRACTOR[contractor.type];

  return (
    <Card aria-labelledby="dc-contratante" className="flex flex-col gap-4 bg-[#FAFCFD] px-[22px] py-5">
      <SectionHead id="dc-contratante" title="Dados do contratante" lead="Usados na nota fiscal da mensalidade. Não aparecem para os pacientes." />
      <dl className="m-0 grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))] gap-x-6 gap-y-3.5">
        <Fact term="Tipo">{kind.label}</Fact>
        <Fact term={contractor.type === 'company' ? 'Razão social' : 'Nome'}>{contractor.legal_name}</Fact>
        <Fact term={kind.document}>{formatDocument(contractor.type, contractor.document)}</Fact>
        <Fact term="Inscrição municipal">{contractor.municipal_registration ?? 'Não informada'}</Fact>
        <Fact term="Endereço fiscal">{addressLine(contractor.fiscal_address)}</Fact>
        <Fact term="E-mail para nota">{contractor.invoice_email}</Fact>
      </dl>
      <span className="text-xs text-text-muted">Os dados do contratante só mudam pelo suporte.</span>
    </Card>
  );
}

function ClinicForm({ clinic, justSaved, onSaved, onLogoChanged }: { clinic: ClinicData; justSaved: boolean; onSaved: () => Promise<void>; onLogoChanged: () => Promise<void> }) {
  const api = useApi();
  const saved = draftOf(clinic);
  const [draft, setDraft] = useState<Draft>(saved);
  const readOnly = !clinic.editable;
  const changes = changesBetween(saved, draft);

  const save = useMutation({
    mutationFn: async () => {
      await api.PUT('/clinic', {
        body: {
          trade_name: draft.trade_name,
          commercial_phone: draft.commercial_phone,
          time_zone: draft.time_zone,
          commercial_address: { ...draft.address, complement: draft.address.complement.trim() === '' ? null : draft.address.complement },
        },
      });
    },
    onSuccess: onSaved,
  });

  const errors = fieldErrors(save.error);
  const addressError = (key: (typeof ADDRESS_KEYS)[number]) => errors[`commercial_address.${key}`];
  const failure = !save.isError
    ? null
    : !isApiError(save.error)
      ? NETWORK_ERROR
      : save.error.violations.length > 0
        ? 'Corrija os campos indicados.'
        : (save.error.detail ?? save.error.title);

  const set = (change: Partial<Draft>) => setDraft({ ...draft, ...change });
  const setAddress = (change: Partial<AddressDraft>) => setDraft({ ...draft, address: { ...draft.address, ...change } });

  const zones = TIME_ZONES.some((zone) => zone.value === saved.time_zone) ? TIME_ZONES : [...TIME_ZONES, { value: saved.time_zone, label: saved.time_zone }];
  const state: Exclude<SaveState, 'readonly'> = changes > 0 ? 'dirty' : justSaved ? 'saved' : 'idle';
  const message = {
    dirty: changes === 1 ? '1 alteração não salva' : `${changes} alterações não salvas`,
    saved: 'Dados salvos. O nome novo já aparece no topo da aplicação.',
    idle: 'Nenhuma alteração.',
  }[state];

  return (
    <>
      <Card aria-labelledby="dc-identificacao" className="flex flex-col gap-4 px-[22px] py-5">
        <SectionHead id="dc-identificacao" title="Identificação" />
        <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-2">
          <Field
            className="wide:col-span-2"
            label="Nome fantasia"
            value={draft.trade_name}
            readOnly={readOnly}
            required
            maxLength={120}
            autoComplete="organization"
            hint="É o nome que os pacientes veem e que aparece no topo da aplicação."
            error={errors.trade_name}
            onChange={(event) => set({ trade_name: event.target.value })}
          />
          <Field
            label="Telefone comercial"
            type="tel"
            value={draft.commercial_phone}
            readOnly={readOnly}
            required
            autoComplete="tel"
            error={errors.commercial_phone}
            onChange={(event) => set({ commercial_phone: event.target.value })}
          />
          <SelectField
            label="Fuso horário"
            value={draft.time_zone}
            disabled={readOnly}
            hint='Define o "hoje" da clínica: agenda, vencimentos e painel.'
            error={errors.time_zone}
            onChange={(time_zone) => set({ time_zone })}
          >
            {zones.map((zone) => (
              <option key={zone.value} value={zone.value}>
                {zone.label}
              </option>
            ))}
          </SelectField>
        </div>
      </Card>

      <ClinicLogoCard logo={clinic.logo} tradeName={clinic.trade_name} editable={!readOnly} onChanged={onLogoChanged} />

      <Card aria-labelledby="dc-endereco" className="flex flex-col gap-4 px-[22px] py-5">
        <SectionHead
          id="dc-endereco"
          title="Endereço comercial"
          lead="Onde o atendimento acontece. Sai nos documentos aos pacientes; a cidade e a UF definem os feriados estaduais e municipais da agenda."
        />
        {errors.commercial_address ? <span className="text-[13px] font-medium text-danger">{errors.commercial_address}</span> : null}
        <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 wide:grid-cols-6">
          <Field
            className="wide:col-span-2"
            label="CEP"
            inputMode="numeric"
            autoComplete="postal-code"
            value={draft.address.cep}
            readOnly={readOnly}
            required
            error={addressError('cep')}
            onChange={(event) => setAddress({ cep: event.target.value })}
          />
          <Field
            className="wide:col-span-3"
            label="Logradouro"
            autoComplete="address-line1"
            value={draft.address.street}
            readOnly={readOnly}
            required
            error={addressError('street')}
            onChange={(event) => setAddress({ street: event.target.value })}
          />
          <Field
            label="Número"
            value={draft.address.number}
            readOnly={readOnly}
            required
            error={addressError('number')}
            onChange={(event) => setAddress({ number: event.target.value })}
          />
          <Field
            className="wide:col-span-2"
            label="Complemento (opcional)"
            autoComplete="address-line2"
            value={draft.address.complement}
            readOnly={readOnly}
            error={addressError('complement')}
            onChange={(event) => setAddress({ complement: event.target.value })}
          />
          <Field
            className="wide:col-span-2"
            label="Bairro"
            value={draft.address.district}
            readOnly={readOnly}
            required
            error={addressError('district')}
            onChange={(event) => setAddress({ district: event.target.value })}
          />
          <Field
            label="Cidade"
            autoComplete="address-level2"
            value={draft.address.city}
            readOnly={readOnly}
            required
            error={addressError('city')}
            onChange={(event) => setAddress({ city: event.target.value })}
          />
          <SelectField label="UF" value={draft.address.state} disabled={readOnly} error={addressError('state')} onChange={(uf) => setAddress({ state: uf })}>
            {UF_CODES.includes(draft.address.state as (typeof UF_CODES)[number]) ? null : <option value={draft.address.state}>{draft.address.state || '—'}</option>}
            {UF_CODES.map((uf) => (
              <option key={uf} value={uf}>
                {uf}
              </option>
            ))}
          </SelectField>
        </div>
      </Card>

      <DocumentPaperCard paperSize={clinic.document_settings.paper_size} editable={!readOnly} hasLogo={clinic.logo !== null} tradeName={clinic.trade_name} onChanged={onLogoChanged} />

      <Contractor contractor={clinic.contractor} />

      {failure ? <ErrorBox title={failure} /> : null}

      {readOnly ? null : (
        <SaveBar state={state} message={message}>
          {state === 'dirty' ? (
            <Button
              variant="secondary"
              onClick={() => {
                setDraft(saved);
                save.reset();
              }}
            >
              Descartar
            </Button>
          ) : null}
          <Button disabled={changes === 0} busy={save.isPending} onClick={() => save.mutate()}>
            Salvar alterações
          </Button>
        </SaveBar>
      )}
    </>
  );
}

/** Clinic data (RN-IAM-007): everyone reads it; only the titular, as the server says in `editable`, changes it. */
export function ClinicDataPage() {
  const queryClient = useQueryClient();
  const [version, setVersion] = useState(0);
  const [justSaved, setJustSaved] = useState(false);

  const clinic = useClinic();

  const onSaved = async () => {
    await Promise.all([queryClient.invalidateQueries({ queryKey: CLINIC_KEY }), queryClient.invalidateQueries({ queryKey: CURRENT_USER_KEY })]);
    setVersion((current) => current + 1);
    setJustSaved(true);
  };

  return (
    <ReadingColumn>
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Dados da clínica</h1>
        <span className="text-sm text-text-muted">Aparecem no topo da aplicação e nos documentos entregues aos pacientes.</span>
      </div>

      {clinic.isPending ? (
        <p role="status" className="m-0 text-text-muted">
          Carregando…
        </p>
      ) : clinic.isError ? (
        <ErrorBox title={isApiError(clinic.error) ? (clinic.error.detail ?? clinic.error.title) : NETWORK_ERROR} />
      ) : (
        <>
          {clinic.data.editable ? null : <Notice tone="neutral">Só o titular da conta altera estes dados. Você pode consultá-los.</Notice>}
          <ClinicForm key={version} clinic={clinic.data} justSaved={justSaved} onSaved={onSaved} onLogoChanged={() => queryClient.invalidateQueries({ queryKey: CLINIC_KEY })} />
        </>
      )}
    </ReadingColumn>
  );
}

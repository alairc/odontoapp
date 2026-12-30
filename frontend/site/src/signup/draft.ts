import type { CaptchaAnswer, ContractorType, SignupAddress, SignupInput, SitePlans } from '@odontoapp/api-client';

export type AddressDraft = Omit<SignupAddress, 'complement'> & { complement: string };

/** The form as its fields hold it. */
export interface Draft {
  contractorType: ContractorType;
  legalName: string;
  document: string;
  municipalRegistration: string;
  tradeName: string;
  commercialPhone: string;
  invoiceEmail: string;
  fiscal: AddressDraft;
  sameAddress: boolean;
  commercial: AddressDraft;
  titularName: string;
  titularEmail: string;
  titularMobile: string;
  accepted: boolean;
}

export type Step = 1 | 2 | 3 | 4;

const emptyAddress: AddressDraft = { cep: '', street: '', number: '', complement: '', district: '', city: '', state: '' };

export const emptyDraft: Draft = {
  contractorType: 'company',
  legalName: '',
  document: '',
  municipalRegistration: '',
  tradeName: '',
  commercialPhone: '',
  invoiceEmail: '',
  fiscal: emptyAddress,
  sameAddress: true,
  commercial: emptyAddress,
  titularName: '',
  titularEmail: '',
  titularMobile: '',
  accepted: false,
};

/** The name of an autonomous dentist follows the full name until someone edits it (RN-ASS-026). */
export function suggestedTradeName(name: string): string {
  return name.trim() === '' ? '' : `Consultório ${name.trim()}`;
}

const optional = (value: string): string | null => (value.trim() === '' ? null : value);
const address = (draft: AddressDraft): SignupAddress => ({ ...draft, complement: optional(draft.complement) });

export function signupInput(draft: Draft, planId: string, texts: SitePlans['meta'], captcha: CaptchaAnswer): SignupInput {
  return {
    plan_id: planId,
    contractor_type: draft.contractorType,
    legal_name: draft.legalName,
    document: draft.document,
    municipal_registration: optional(draft.municipalRegistration),
    trade_name: draft.tradeName,
    commercial_phone: draft.commercialPhone,
    invoice_email: optional(draft.invoiceEmail),
    fiscal_address: address(draft.fiscal),
    // The same address is a copy: later each one changes alone (RN-ASS-029).
    commercial_address: address(draft.sameAddress ? draft.fiscal : draft.commercial),
    titular: { name: draft.titularName, email: draft.titularEmail, mobile: draft.titularMobile },
    terms_version: texts.terms_version,
    privacy_version: texts.privacy_version,
    captcha,
  };
}

const ADDRESS_REQUIRED = {
  cep: 'Informe o CEP.',
  street: 'Informe o logradouro.',
  number: 'Informe o número.',
  district: 'Informe o bairro.',
  city: 'Informe a cidade.',
  state: 'Escolha a UF.',
} as const;

function missingAddress(field: 'fiscal_address' | 'commercial_address', draft: AddressDraft): [string, string, string][] {
  return (Object.keys(ADDRESS_REQUIRED) as (keyof typeof ADDRESS_REQUIRED)[]).map((key) => [`${field}.${key}`, draft[key], ADDRESS_REQUIRED[key]]);
}

/**
 * What is still empty in a step, by the names of the API. Only a quick answer
 * before the next step: the server checks everything again (ADR-0006 §5).
 */
export function missingFields(step: Step, draft: Draft): Record<string, string> {
  const company = draft.contractorType === 'company';
  const required: [string, string, string][] =
    step === 2
      ? [
          ['legal_name', draft.legalName, company ? 'Informe a razão social.' : 'Informe o nome completo.'],
          ['document', draft.document, company ? 'Informe o CNPJ.' : 'Informe o CPF.'],
          ...(company ? [['municipal_registration', draft.municipalRegistration, 'Informe a inscrição municipal.'] as [string, string, string]] : []),
          ['trade_name', draft.tradeName, 'Informe o nome fantasia.'],
          ['commercial_phone', draft.commercialPhone, 'Informe o telefone comercial.'],
          ...missingAddress('fiscal_address', draft.fiscal),
          ...(draft.sameAddress ? [] : missingAddress('commercial_address', draft.commercial)),
        ]
      : step === 3
        ? [
            ['titular.name', draft.titularName, 'Informe o seu nome.'],
            ['titular.email', draft.titularEmail, 'Informe o seu e-mail.'],
            ['titular.mobile', draft.titularMobile, 'Informe o seu celular.'],
            ['terms_version', draft.accepted ? 'sim' : '', 'Aceite os Termos de Uso e a Política de Privacidade para continuar.'],
          ]
        : [];

  return Object.fromEntries(required.filter(([, value]) => value.trim() === '').map(([field, , message]) => [field, message]));
}

/** The step that shows a field of the API. */
export function stepOf(field: string): Step {
  if (field === 'contractor_type') {
    return 1;
  }

  return field.startsWith('titular') || field === 'terms_version' || field === 'privacy_version' ? 3 : 2;
}

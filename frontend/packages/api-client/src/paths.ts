/**
 * Types of the API routes the screens use, in the shape openapi-typescript
 * generates. Written by hand until the OpenAPI document exists (T-056, T-118):
 * then this file gives way to the generated one, with the same names.
 */

import type { Reason } from './problem';

type NoParams = { query?: never; header?: never; path?: never; cookie?: never };
type PathParams<P> = { query?: never; header?: never; path: P; cookie?: never };
type QueryParams<Q> = { query?: Q; header?: never; path?: never; cookie?: never };
type Json<T> = { headers: Record<string, unknown>; content: { 'application/json': T } };
type Empty = { headers: Record<string, unknown>; content?: never };
type Body<T> = { content: { 'application/json': T } };

export type UserKind = 'professional' | 'collaborator';
export type AgendaColorName = 'dark_green' | 'gray' | 'green' | 'blue' | 'yellow' | 'red';

/** GET /me */
export interface CurrentUser {
  id: string;
  name: string;
  email: string;
  kind: UserKind;
  titular: boolean;
  agenda_color: AgendaColorName | null;
  cro: { number: string; state: string } | null;
  clinic: { id: string; name: string };
}

/** PUT /me/password (RN-IAM-018). */
export interface ChangePasswordRequest {
  current_password: string;
  password: string;
  password_confirmation: string;
}

export interface CurrentUserResponse {
  data: CurrentUser;
  meta: { time_zone: string };
}

/** GET /auth/captcha: proof of work of the login (D-032, RN-IAM-017). */
export interface CaptchaChallenge {
  challenge: string;
  difficulty: number;
  expires_at: string;
}

export interface CaptchaAnswer {
  challenge: string;
  solution: string;
}

export interface LoginRequest {
  email: string;
  password: string;
  captcha?: CaptchaAnswer;
}

/** POST /invitations/inspect: what the invitation screen shows (RN-IAM-010). */
export interface InvitationView {
  name: string;
  email: string;
  kind: UserKind;
  titular: boolean;
  clinic_name: string;
  expires_at: string;
}

export interface AcceptInvitationRequest {
  token: string;
  password: string;
  password_confirmation: string;
}

/** GET /permissions: the catalog, by area of the screen (RN-IAM-029). */
export interface PermissionArea {
  area: string;
  permissions: { key: string; description: string }[];
}

/** GET /users: a member of the clinic (RN-IAM-015, RN-IAM-016). */
export interface Member {
  user_id: string;
  name: string;
  email: string;
  kind: UserKind;
  titular: boolean;
  agenda_color: AgendaColorName | null;
  cro_number: string | null;
  cro_state: string | null;
  joined_at: string;
  removed_at: string | null;
  /** The viewer may remove this user, keys aside (RN-IAM-036, T-132). */
  may_remove: boolean;
  /** The viewer may bring this removed user back (RN-IAM-036, T-132). */
  may_reactivate: boolean;
}

export interface PendingInvitation {
  invitation_id: string;
  name: string;
  email: string;
  kind: UserKind;
  issued_at: string;
  expires_at: string;
  expired: boolean;
}

/** GET /users/{user}/permissions: the keys and what the viewer may change (RN-IAM-022 to 024). */
export interface UserPermissions {
  user_id: string;
  titular: boolean;
  permissions: string[];
  may_change_permissions: boolean;
  may_change_kind: boolean;
}

export interface ChangeKindRequest {
  kind: UserKind;
  agenda_color?: AgendaColorName | null;
  cro_number?: string | null;
  cro_state?: string | null;
}

/** An invitation made or made again; emailed is false when its e-mail did not go out (RN-NOT-006). */
export interface SentInvitation {
  invitation_id: string;
  emailed: boolean;
}

/** POST /users/invitations (RN-IAM-010, RN-IAM-016). */
export interface InviteUserRequest {
  name: string;
  email: string;
  kind: UserKind;
  agenda_color?: AgendaColorName | null;
  cro_number?: string | null;
  cro_state?: string | null;
}

export interface UpdateProfileRequest {
  name: string;
  agenda_color?: AgendaColorName | null;
  cro_number?: string | null;
  cro_state?: string | null;
}

/** An address of the clinic, as GET /clinic gives it and PUT /clinic takes it (RN-IAM-007). */
export interface ClinicAddress {
  cep: string;
  street: string;
  number: string;
  complement: string | null;
  district: string;
  city: string;
  state: string;
}

export type ContractorType = 'company' | 'individual';

/** GET /clinic: every member reads it; only the titular gets `editable` (RN-IAM-007). */
export interface ClinicData {
  trade_name: string;
  commercial_phone: string;
  time_zone: string;
  commercial_address: ClinicAddress;
  /** The contract of the subscription: read only in the application (backoffice). */
  contractor: {
    type: ContractorType;
    legal_name: string;
    /** CNPJ or CPF without the mask. */
    document: string;
    municipal_registration: string | null;
    fiscal_address: ClinicAddress;
    invoice_email: string;
  };
  /** The logo, if any (D-082); the image comes by GET /clinic/logo/link. */
  logo: ClinicLogo | null;
  /** How the clinic prints its documents (RN-PRO-045, D-085): A5 until the titular chooses A4. */
  document_settings: { paper_size: PaperSize };
  editable: boolean;
}

/** Paper of the printed documents (RN-PRO-045). */
export type PaperSize = 'A5' | 'A4';

/** The logo of the clinic (D-082): PNG or JPEG up to 2 MB. */
export interface ClinicLogo {
  id: string;
  type: 'png' | 'jpeg';
  media_type: string;
  size_bytes: number;
  uploaded_at: string;
}

/** A link of 5 minutes to the bytes of a file (ADR-0017 §3): a URL of the API itself. */
export interface FileLink {
  url: string;
  expires_at: string;
}

/** PUT /clinic (RN-IAM-007): what the titular changes. */
export interface UpdateClinicDataRequest {
  trade_name: string;
  commercial_phone: string;
  time_zone: string;
  commercial_address: ClinicAddress;
}

/** Patients (PRD-002) */
export type Gender = 'female' | 'male' | 'other' | 'not_informed';
export type MaritalStatus = 'single' | 'married' | 'stable_union' | 'divorced' | 'widowed';

export interface PatientAddress {
  cep: string | null;
  street: string | null;
  number: string | null;
  complement: string | null;
  district: string | null;
  city: string | null;
  state: string | null;
}

export interface LegalGuardian {
  name: string | null;
  cpf: string | null;
  relationship: string | null;
}

/** What the form sends to register or edit a patient; only the name is required (RN-PAC-002). */
export interface PatientInput {
  name: string;
  cpf?: string | null;
  birth_date?: string | null;
  gender?: Gender | null;
  marital_status?: MaritalStatus | null;
  rg?: string | null;
  profession?: string | null;
  email?: string | null;
  mobile?: string | null;
  phone?: string | null;
  referral?: string | null;
  address?: Partial<PatientAddress>;
  reference_dentist_id?: string | null;
  guardian?: Partial<LegalGuardian>;
  price_table_id?: string | null;
  insurance_card?: string | null;
}

/** GET /patients/{patient}: the basic record (RN-PAC-023), digits as stored. */
export interface Patient {
  patient_id: string;
  name: string;
  cpf: string | null;
  birth_date: string | null;
  age: number | null;
  gender: Gender | null;
  marital_status: MaritalStatus | null;
  rg: string | null;
  profession: string | null;
  email: string | null;
  mobile: string | null;
  phone: string | null;
  referral: string | null;
  address: PatientAddress;
  reference_dentist_id: string | null;
  /** The insurance price table, or null for Particular (RN-PAC-008). */
  price_table_id: string | null;
  insurance_card: string | null;
  guardian: LegalGuardian | null;
  guardian_missing: boolean;
  version: number;
  registered_at: string;
  updated_at: string;
  removed_at: string | null;
}

/** A patient of the list or of the autocomplete: never the full CPF (RN-PAC-021). */
export interface PatientSummary {
  patient_id: string;
  name: string;
  masked_cpf: string | null;
  mobile: string | null;
  birth_date: string | null;
  age: number | null;
  registered_at: string;
}

export interface PatientPage {
  data: PatientSummary[];
  meta: { next_cursor: string | null; per_page: number };
}

/** GET /professionals: active professionals of the clinic (T-151). */
export interface Professional {
  user_id: string;
  name: string;
  agenda_color: AgendaColorName | null;
}

/** Scheduling (PRD-003) */
export type AppointmentStatus = 'scheduled' | 'confirmed' | 'cancelled' | 'missed' | 'attended';
export type AppointmentKind = 'treatment' | 'commitment';
export type AgendaView = 'week' | 'day' | 'side_by_side';

/** An appointment as the grid draws it (RN-AGE-044). */
export interface AgendaAppointment {
  id: string;
  kind: AppointmentKind;
  status: AppointmentStatus;
  start: string;
  end: string;
  patient_id: string | null;
  patient_name: string | null;
  description: string | null;
  reminder_done: boolean;
  version: number;
}

/** One day of one agenda (RN-AGE-041, T-179): grid, blocks, holidays, appointments, released times. */
export interface AgendaDay {
  date: string;
  /** ISO weekday: 1 is Monday, 7 is Sunday. */
  weekday: number;
  working: boolean;
  hours: { start: string; end: string } | null;
  slot_minutes: number;
  closed: boolean;
  holidays: { name: string; source: string; blocks_agenda: boolean }[];
  weekly_blocks: { start: string; end: string }[];
  blocks: { id: string; start: string | null; end: string | null; reason: string | null }[];
  appointments: AgendaAppointment[];
  released: { start: string; end: string; waitlist: number }[];
}

export interface AgendaDays {
  today: string;
  professional_id: string;
  days: AgendaDay[];
  /** Anamnesis alerts by patient (RN-PRO-011); null without clinical.view (D-081). */
  patient_alerts?: Record<string, string[]> | null;
}

/** GET /appointments/{appointment}: the appointment with its history (RN-AGE-034, T-188). */
export interface Appointment {
  id: string;
  professional_id: string;
  kind: AppointmentKind;
  patient_id: string | null;
  description: string | null;
  note: string | null;
  date: string;
  start: string;
  end: string;
  status: AppointmentStatus;
  reminder: { done_at: string; done_by: string } | null;
  status_history: { from: AppointmentStatus; to: AppointmentStatus; changed_by: string; changed_at: string; reason: string | null }[];
  version: number;
  /** Names of who appears in the history and the reminder; only in the GET. */
  people?: Record<string, string>;
  /** Anamnesis alerts of the patient (RN-PRO-011), only in the GET; null without clinical.view (D-081). */
  patient_alerts?: string[] | null;
}

/** POST agendas/{professional}/appointments (T-166); the series and the rescheduling share the time fields. */
export interface ScheduleAppointmentInput {
  kind: AppointmentKind;
  date: string;
  start: string;
  end: string;
  patient_id?: string | null;
  description?: string | null;
  note?: string | null;
  /** Warnings the user confirmed (T-164): APPOINTMENT_IN_PAST, PATIENT_DOUBLE_BOOKED. */
  confirmations?: string[];
  /** A treatment booked from the waitlist closes the request as fitted (T-185). */
  waitlist_request_id?: string | null;
}

export type RepeatEvery = 'week' | '2_weeks' | '4_weeks' | 'month';

/** POST agendas/{professional}/appointment-series[/preview] (T-176): a treatment repeats every/times, a commitment until a date. */
export interface AppointmentSeriesInput extends ScheduleAppointmentInput {
  repeat: { every?: RepeatEvery; times?: number; until?: string; except?: string[] };
}

export type SeriesDateStatus = 'free' | 'skipped' | 'left_out' | 'conflict';

/** One date of the preview (T-177); `date` is null when the month lacks the day. */
export interface SeriesDate {
  position: number;
  date: string | null;
  month: string;
  status: SeriesDateStatus;
  reasons: Reason[];
  warnings: Reason[];
  holidays: { name: string; source: string }[];
}

export interface SeriesPreview {
  dates: SeriesDate[];
  to_book: number;
  bookable: boolean;
}

/** POST agendas/{professional}/blocks (T-171): a period of days, the same times each day, or the whole day without times. */
export interface AgendaBlockInput {
  from: string;
  to?: string | null;
  start?: string | null;
  end?: string | null;
  reason?: string | null;
}

export interface AgendaBlock {
  id: string;
  professional_id: string;
  from: string;
  to: string;
  start: string | null;
  end: string | null;
  reason: string | null;
}

/** An active appointment a new block, grid or holiday now meets (T-172, T-193). */
export interface AffectedAppointment {
  id: string;
  professional_id: string;
  kind: AppointmentKind;
  patient_id: string | null;
  /** Null for a commitment or a removed patient. */
  patient_name: string | null;
  description: string | null;
  date: string;
  start: string;
  end: string;
  status: AppointmentStatus;
  problems: string[];
}

/** GET and PUT /agenda-preferences (RN-AGE-042, T-182). */
export interface AgendaPreferences {
  view: AgendaView;
  date: string | null;
  professional_id: string | null;
  side_by_side: string[];
}

/** GET agendas?date=&professionals[]= (RN-AGE-046, T-179): one day, one column per professional. */
export interface AgendasSideBySide {
  today: string;
  date: string;
  columns: { professional_id: string; day: AgendaDay }[];
  /** Anamnesis alerts by patient (RN-PRO-011); null without clinical.view (D-081). */
  patient_alerts?: Record<string, string[]> | null;
}

/** One appointment found by GET agendas/{professional}/appointments?q= (RN-AGE-045, T-181). */
export interface FoundAppointment extends AgendaAppointment {
  date: string;
}

export type WaitlistShift = 'any' | 'morning' | 'afternoon';
export type WaitlistStatus = 'open' | 'fitted' | 'closed' | 'expired';

/** A request of the waitlist (RN-AGE-050, T-183). */
export interface WaitlistRequest {
  id: string;
  patient_id: string;
  patient_name: string | null;
  patient_phone: string | null;
  /** Null is "any professional". */
  professional_id: string | null;
  /** ISO weekdays; empty is any day. */
  weekdays: number[];
  shift: WaitlistShift;
  until: string | null;
  note: string | null;
  status: WaitlistStatus;
  appointment_id: string | null;
  created_at: string;
  closed_at: string | null;
  version: number;
}

/** POST /waitlist and PUT /waitlist/{waitlistRequest} (the patient does not change). */
export interface WaitlistRequestInput {
  patient_id?: string | null;
  professional_id: string | null;
  weekdays: number[];
  shift: WaitlistShift;
  until: string | null;
  note: string | null;
}

/** One version of the grid (RN-AGE-002, 006, 021, T-158): days with their hours and the slots closed every week. */
export interface WorkingHoursGrid {
  /** Null on the default grid nobody changed. */
  effective_from: string | null;
  slot_minutes: number;
  days: { weekday: number; start: string; end: string }[];
  weekly_blocks: { weekday: number; start: string }[];
}

/** PUT agendas/{professional}/working-hours: the whole grid, from a day on (RN-AGE-007). */
export interface WorkingHoursInput {
  effective_from: string | null;
  slot_minutes: number;
  days: { weekday: number; start: string; end: string }[];
  weekly_blocks: { weekday: number; start: string }[];
}

/** GET holidays?from=&to=: one entry per day, national or of the clinic (RN-AGE-040, T-174). */
export interface HolidayDay {
  date: string;
  name: string;
  source: 'national' | 'clinic';
  blocks_agenda: boolean;
  holiday_id: string | null;
}

export interface ClinicHoliday {
  id: string;
  from: string;
  to: string;
  name: string;
  blocks_agenda: boolean;
}

export interface ClinicHolidayInput {
  from: string | null;
  to: string | null;
  name: string | null;
  blocks_agenda: boolean;
}

/** An earlier text of an evolution or addendum, replaced by a correction (RN-PRO-004). */
export interface ClinicalNoteVersion {
  number: number;
  date: string | null;
  text: string;
  replaced_by: string;
  replaced_by_name: string | null;
  replaced_at: string;
  reason: string;
}

/** An evolution or addendum (RN-PRO-001 to 007); an evolution carries its addenda. */
export interface ClinicalNote {
  id: string;
  patient_id: string;
  kind: 'evolution' | 'addendum';
  addendum_of: string | null;
  appointment: { id: string; starts_at: string } | null;
  date: string | null;
  text: string;
  author_id: string;
  author_name: string | null;
  recorded_at: string;
  editable_until: string;
  corrected: boolean;
  versions: ClinicalNoteVersion[];
  annulled: { by: string; by_name: string | null; at: string; reason: string } | null;
  may_correct: boolean;
  may_annul: boolean;
  may_add_addendum: boolean;
  version: number;
  addenda?: ClinicalNote[];
}

export interface RecordClinicalNoteInput {
  date: string;
  text: string;
  appointment_id: string | null;
}

export interface CorrectClinicalNoteInput {
  version: number;
  date: string | null;
  text: string;
  reason: string;
}

/** An appointment of the patient on a day, to link the evolution (RN-PRO-006). */
export interface NoteAppointment {
  id: string;
  starts_at: string;
  ends_at: string;
  status: 'scheduled' | 'confirmed' | 'attended';
  professional_id: string;
  professional_name: string | null;
}

/** A category of evolution templates (RN-PRO-003). */
export interface NoteTemplateCategory {
  id: string;
  name: string;
  phrases: string[];
  version: number;
}

export interface NoteTemplateCategoryInput {
  name: string;
  phrases: string[];
}

/** Use of a prescription item (RN-PRO-040). */
export type PrescriptionUse = 'internal' | 'external';

/** A prescription template of the clinic (RN-PRO-040, D-085). */
export interface PrescriptionTemplate {
  id: string;
  name: string;
  use: PrescriptionUse;
  concentration: string | null;
  presentation: string | null;
  posology: string | null;
  description: string | null;
  /** The item the template gives a prescription (E4-4): the description goes on a line under the posology. */
  as_item: PrescriptionItem;
  version: number;
}

/** An item of a prescription (RN-PRO-042). */
export interface PrescriptionItem {
  medication: string;
  concentration: string | null;
  presentation: string | null;
  posology: string | null;
  use: PrescriptionUse;
}

export type PrescriptionStatus = 'draft' | 'issued' | 'annulled';

/** A prescription of the patient (RN-PRO-042, 046, 049): items in the order typed. */
export interface Prescription {
  id: string;
  patient_id: string;
  status: PrescriptionStatus;
  professional_id: string;
  professional_name: string | null;
  items: PrescriptionItem[];
  guidance: string | null;
  created_by: string;
  created_by_name: string | null;
  created_at: string;
  updated_at: string;
  issued: IssuedDocumentData | null;
  annulled: { by: string; by_name: string | null; at: string; reason: string } | null;
  may_edit: boolean;
  may_issue: boolean;
  may_annul: boolean;
  version: number;
}

export interface PrescriptionInput {
  professional_id?: string | null;
  items: PrescriptionItem[];
  guidance?: string | null;
}

export interface PrescriptionTemplateInput {
  name: string;
  use: PrescriptionUse;
  concentration?: string | null;
  presentation?: string | null;
  posology?: string | null;
  description?: string | null;
}

export type CertificateStatus = 'draft' | 'issued' | 'annulled';
export type CertificatePurpose = 'work' | 'school' | 'other';

/** What an issued document stored to print (RN-PRO-049). */
export interface IssuedDocumentData {
  at: string;
  patient_name: string;
  professional_name: string;
  license_number: string;
  license_state: string;
  clinic_name: string;
  clinic_address: string;
  clinic_city: string;
  clinic_state: string;
  clinic_phone: string;
  document_date: string;
}

/** A certificate of the patient (RN-PRO-043, 046, 049, D-085). */
export interface Certificate {
  id: string;
  patient_id: string;
  status: CertificateStatus;
  professional_id: string;
  professional_name: string | null;
  date: string;
  start_time: string | null;
  end_time: string | null;
  leave_days: number;
  purpose: CertificatePurpose;
  other_purpose: string | null;
  cid: string | null;
  cid_consent: { by: string; by_name: string | null; at: string } | null;
  /** The fixed text of the certificate, as it prints. */
  text: string;
  created_by: string;
  created_by_name: string | null;
  created_at: string;
  updated_at: string;
  issued: IssuedDocumentData | null;
  annulled: { by: string; by_name: string | null; at: string; reason: string } | null;
  may_edit: boolean;
  may_issue: boolean;
  may_annul: boolean;
  version: number;
}

export interface CertificateInput {
  professional_id?: string | null;
  date: string;
  start_time?: string | null;
  end_time?: string | null;
  leave_days?: number | null;
  purpose: CertificatePurpose;
  other_purpose?: string | null;
  cid?: string | null;
  cid_consent?: boolean | null;
}

/** Answers of an anamnesis (RN-PRO-010): "yes"/"no", an option code, a list of codes or a text; details under "<key>_detail". */
export type AnamnesisAnswers = Record<string, string | string[]>;

/** A version of the anamnesis (RN-PRO-012 to 015); answers only in the current one and in GET anamnesis/{id}. */
export interface AnamnesisVersion {
  id: string;
  patient_id: string;
  questionnaire_version: number;
  source: 'clinic' | 'patient';
  filled_by: string | null;
  filled_by_name: string | null;
  filled_at: string;
  declared_at: string;
  alerts: string[];
  reviewed: { by: string; by_name: string | null; at: string } | null;
  needs_review: boolean;
  may_review: boolean;
  current: boolean;
  version: number;
  answers?: AnamnesisAnswers;
}

/** The open anamnesis link of the patient, without its URL (RN-PRO-016, T-200). */
export interface OpenAnamnesisLink {
  id: string;
  issued_at: string;
  expires_at: string;
  expired: boolean;
}

/** GET patients/{patient}/anamnesis. */
export interface PatientAnamnesis {
  current: AnamnesisVersion | null;
  versions: AnamnesisVersion[];
  link: OpenAnamnesisLink | null;
}

export interface AnamnesisQuestion {
  key: string;
  group: string;
  kind: 'yes_no' | 'choice' | 'multi' | 'text';
  label: string;
  options: { code: string; label: string; alert: boolean }[];
  detail_key: string | null;
  detail_label: string | null;
  alert: boolean;
}

/** A version of the questionnaire (RN-PRO-010). */
export interface AnamnesisQuestionnaire {
  version: number;
  sections: { key: string; title: string; questions: AnamnesisQuestion[] }[];
}

export interface AnamnesisInput {
  answers: AnamnesisAnswers;
  declared: boolean;
}

/** POST patients/{patient}/anamnesis-links: the URL comes only now (T-200). */
export interface IssuedAnamnesisLink {
  id: string;
  url: string;
  issued_at: string;
  expires_at: string;
  emailed_to: string | null;
  /** The e-mail was asked for and did not go out; the link works (RN-NOT-006). */
  email_failed: boolean;
}

/** POST anamnesis-link/inspect: what the patient's page shows (RN-PRO-016). */
export interface AnamnesisLinkPage {
  first_name: string;
  clinic_name: string;
  expires_at: string;
  questionnaire: AnamnesisQuestionnaire;
}

/** An exam of the catalog (RN-PRO-020); inactive ones stay in old requests. */
export interface CatalogExam {
  id: string;
  name: string;
  active: boolean;
}

/** A group of procedures (RN-CAT-001); `procedures` counts active and inactive ones. */
export interface ProcedureGroup {
  id: string;
  name: string;
  procedures: number;
  version: number;
}

/** A procedure of the catalog (RN-CAT-002); with `table_id`, also its price there, or null (RN-CAT-015). */
export interface CatalogProcedure {
  id: string;
  group_id: string;
  name: string;
  code: string | null;
  tuss_code: string | null;
  active: boolean;
  version: number;
  price_cents?: number | null;
}

export interface CatalogProcedureInput {
  group_id: string;
  name: string;
  code?: string | null;
  tuss_code?: string | null;
}

/** A price table: the Particular one and one per insurance (RN-CAT-003, RN-CAT-014). */
export interface PriceTable {
  id: string;
  name: string;
  active: boolean;
  particular: boolean;
  version: number;
}

/** One line of a price adjustment, before → after in cents (RN-CAT-007). */
export interface AdjustmentItem {
  procedure_id: string;
  name: string;
  active: boolean;
  before_cents: number;
  after_cents: number;
}

export interface AdjustmentPreview {
  table_id: string;
  percent: string;
  items: AdjustmentItem[];
}

export interface AdjustmentPreviewInput {
  percent: string;
  group_id?: string | null;
  procedure_ids?: string[];
  inactive?: boolean;
}

/** A group of the exam catalog, with its exams in order (RN-PRO-020). */
export interface ExamGroup {
  id: string;
  name: string;
  exams: CatalogExam[];
  version: number;
}

export type ExamFileType = 'jpeg' | 'png' | 'heic' | 'pdf' | 'dicom';

/** A result file of an exam request (RN-PRO-030 to 033). */
export interface ExamFile {
  id: string;
  request_id: string;
  name: string;
  type: ExamFileType;
  media_type: string;
  size_bytes: number;
  previewable: boolean;
  uploaded_by: string;
  uploaded_by_name: string | null;
  uploaded_at: string;
  may_remove: boolean;
}

/** An exam request (RN-PRO-021, 023): removed without results, annulled with them. */
export interface ExamRequest {
  id: string;
  patient_id: string;
  requester_id: string;
  requester_name: string | null;
  date: string;
  exams: { id: string; name: string }[];
  note: string | null;
  recorded_by: string;
  recorded_by_name: string | null;
  recorded_at: string;
  result_files: number;
  files: ExamFile[];
  annulled: { by: string; by_name: string | null; at: string; reason: string } | null;
  may_remove: boolean;
  may_annul: boolean;
  version: number;
}

export interface ExamRequestInput {
  requester_id: string | null;
  date: string;
  exam_ids: string[];
  note: string | null;
}

/** GET exam-storage (RN-PRO-034): what the clinic uses of its quota. */
export interface ExamStorage {
  used_bytes: number;
  /** Null when the plan has no limit (RN-ASS-004). */
  limit_bytes: number | null;
  limit: string | null;
}

/** The use of one limit of the plan; null is unlimited. */
export interface SeatUse {
  used: number;
  limit: number | null;
  near_limit: boolean;
}

/** GET subscription/usage (RN-ASS-012), for the titular only. */
export interface PlanUsage {
  professionals: SeatUse;
  users: SeatUse;
  exam_storage: { used_bytes: number; limit_bytes: number | null; near_limit: boolean };
}

/** GET subscription/status (RN-ASS-062): the financial part only for whoever sees the invoices, the trial only for the titular. */
export interface SubscriptionStatus {
  status: 'trial' | 'active' | 'delinquent' | 'suspended';
  trial: { ends_on: string; days_left: number } | null;
  overdue: { due_on: string; days_overdue: number; regularize_by: string } | null;
  sees_invoices: boolean;
  payment_instructions: string | null;
  support_email: string | null;
}

export type BillingPeriod = 'monthly' | 'yearly';

/** GET subscription (RN-ASS-072), for the titular only; null without a plan. */
export interface ClinicSubscription {
  plan_id: string;
  plan_name: string;
  /** The price of the next invoice. */
  price_cents: number;
  billing_period: BillingPeriod;
  /** Already announced, for the invoices issued from that day (RN-ASS-005). */
  new_price: { price_cents: number; from: string } | null;
  next_invoice_on: string;
}

/** GET subscription/invoices (RN-ASS-057, RN-ASS-062), the newest first. */
export interface ClinicInvoice {
  invoice_id: string;
  number: number;
  plan_name: string;
  period_starts_on: string;
  period_ends_on: string;
  amount_cents: number;
  issued_on: string;
  due_on: string;
  state: 'open' | 'in_grace' | 'delinquent' | 'paid' | 'cancelled';
  days_overdue: number;
  paid_on: string | null;
  fiscal_note: { number: string; issued_on: string; files: ('pdf' | 'xml')[] } | null;
}

/** GET subscription/plan-changes (RN-ASS-070), the newest first. */
export interface PlanChange {
  request_id: string;
  plan_id: string;
  plan_name: string;
  price_cents: number;
  billing_period: BillingPeriod;
  status: 'open' | 'confirmed' | 'rejected' | 'replaced';
  requested_at: string;
  decided_at: string | null;
}

/** GET removed-professional-appointments (RN-AGE-047, T-187). */
export interface RemovedProfessionalAppointments {
  professional_id: string;
  professional_name: string;
  appointments: FoundAppointment[];
}

/** Situation of a treatment plan (RN-PLA-020, 021, 024, 027, 040): discarded plans never come back. */
export type TreatmentPlanStatus = 'draft' | 'refused' | 'approved' | 'concluded' | 'cancelled';
/** Clinical situation of an item (RN-PLA-030): done when every unit is, cancelled by an amendment. */
export type TreatmentPlanItemStatus = 'pending' | 'done' | 'cancelled';
/** Payment methods, in the order of the screen (RN-FIN-005). */
export type PaymentMethod = 'cash' | 'credit_card' | 'debit_card' | 'pix' | 'transfer' | 'boleto' | 'check';
/** Region of a plan item (RN-PLA-013): arches, sextants or the whole mouth. */
export type PlanRegion = 'upper_arch' | 'lower_arch' | 'sextant_1' | 'sextant_2' | 'sextant_3' | 'sextant_4' | 'sextant_5' | 'sextant_6' | 'whole_mouth';
/** Faces of a tooth (RN-PLA-013, T-270): O stands for O/I and L for L/P. */
export type PlanFace = 'M' | 'D' | 'O' | 'V' | 'L';
/** The discount of a plan (RN-PLA-012): cents, or percent in hundredths (1050 = 10,5%, T-272). */
export interface PlanDiscount {
  kind: 'amount' | 'percent';
  value: number;
}

/** An item of a plan (RN-PLA-010, 011, 013): copied from the catalog and editable. */
export interface TreatmentPlanItem {
  id: string;
  procedure_id: string;
  description: string;
  unit_price_cents: number;
  quantity: number;
  total_cents: number;
  teeth: number[];
  region: PlanRegion | null;
  faces: PlanFace[];
  status: TreatmentPlanItemStatus;
  done_units: number;
  cancellation: { by: string; by_name: string | null; at: string; keeps_value: boolean } | null;
  executions: PlanItemExecution[];
}

/** A unit done of an item (RN-PLA-030, 031): undoing keeps the record. */
export interface PlanItemExecution {
  id: string;
  performed_on: string;
  professional_id: string;
  professional_name: string | null;
  recorded_by: string;
  recorded_by_name: string | null;
  recorded_at: string;
  undone: boolean;
  undone_by: string | null;
  undone_by_name: string | null;
  undone_at: string | null;
}

/** A treatment plan of a patient (PRD-006 §2): a quote, then approved, concluded or cancelled. */
export interface TreatmentPlan {
  id: string;
  number: string;
  patient_id: string;
  status: TreatmentPlanStatus;
  responsible_id: string;
  responsible_name: string | null;
  price_table_id: string;
  price_table: { id: string; name: string; active: boolean; particular: boolean } | null;
  plan_date: string;
  notes: string | null;
  validity_days: number;
  valid_until: string;
  expired: boolean;
  discount: PlanDiscount | null;
  subtotal_cents: number;
  discount_cents: number;
  total_cents: number;
  items: TreatmentPlanItem[];
  refusal: { reason: string | null; by: string; by_name: string | null; at: string } | null;
  approval: { by: string; by_name: string | null; at: string; payment_method: PaymentMethod; installments_count: number; down_payment: boolean } | null;
  conclusion: { reason: string | null; by: string; by_name: string | null; at: string } | null;
  cancellation: {
    reason: string | null;
    by: string;
    by_name: string | null;
    at: string;
    refund_cents: number;
    refunded_on: string | null;
    refund_method: PaymentMethod | null;
    retained_cents: number;
    retention_reason: string | null;
  } | null;
  created_by: string;
  created_by_name: string | null;
  created_at: string;
  updated_at: string;
  may_edit: boolean;
  may_discard: boolean;
  may_execute: boolean;
  may_close: boolean;
  may_cancel: boolean;
  may_amend: boolean;
  version: number;
}

/** An installment proposed or confirmed (RN-FIN-001 to 005). */
export interface InstallmentTerms {
  number: number;
  amount_cents: number;
  due_date: string;
  payment_method: PaymentMethod;
}

/** GET installment-proposal: the even split to start the approval from (RN-FIN-001, 002). */
export interface InstallmentProposal {
  total_cents: number;
  installments: InstallmentTerms[];
}

/**
 * POST approval (T-279): the plan's method and either installments_count with
 * first_due_date, or the installments as typed; the down payment is the first
 * one, paid on approval (RN-FIN-004).
 */
export interface PlanApprovalRequest {
  version: number;
  payment_method: PaymentMethod | null;
  installments_count?: number | null;
  first_due_date?: string | null;
  installments?: { amount_cents: number | null; due_date: string | null; payment_method?: PaymentMethod | null }[];
  down_payment?: boolean;
}

export type InstallmentStatus = 'open' | 'partially_paid' | 'paid' | 'cancelled';

/** A payment of an installment (RN-FIN-010, 014): a reversal keeps it, marked. */
export interface InstallmentPayment {
  id: string;
  amount_cents: number;
  paid_on: string;
  payment_method: PaymentMethod;
  recorded_by: string;
  recorded_by_name: string | null;
  recorded_at: string;
  reversed: boolean;
  reversal: { by: string; by_name: string | null; at: string; reason: string } | null;
}

export interface PlanInstallment {
  id: string;
  number: number;
  amount_cents: number;
  due_date: string;
  payment_method: PaymentMethod;
  paid_cents: number;
  balance_cents: number;
  status: InstallmentStatus;
  overdue: boolean;
  invoice_issued: boolean;
  /** Today; by credit card, the due date (RN-FIN-011). */
  suggested_paid_on: string;
  payments: InstallmentPayment[];
}

/** GET treatment-plans/{plan}/installments: the account of an approved plan (TP-2, TP-3). */
export interface PlanAccount {
  plan_id: string;
  patient_id: string;
  number: string;
  version: number;
  total_cents: number;
  paid_cents: number;
  open_cents: number;
  overdue_cents: number;
  settled: boolean;
  cancellation: { cancelled_on: string; refund_cents: number; retained_cents: number } | null;
  approved_on: string;
  may_manage_payments: boolean;
  installments: PlanInstallment[];
}

/** An installment before or after an amendment (RN-PLA-033): paid ones never change. */
export interface AmendedInstallment {
  number: number;
  amount_cents: number;
  due_date: string;
  payment_method: PaymentMethod;
  paid_cents: number;
  status: InstallmentStatus;
}

/** POST amendment-preview: the value and the installments before and after, nothing saved (RN-PLA-033, T-292). */
export interface AmendmentPreview {
  previous_total_cents: number;
  total_cents: number;
  paid_cents: number;
  installments_before: AmendedInstallment[];
  installments_after: AmendedInstallment[];
}

/** The whole list of items of the amended plan (T-292), and the new installment when every one is paid. */
export interface PlanAmendmentRequest {
  version: number;
  items: TreatmentPlanItemInput[];
  new_installment?: { due_date: string | null; payment_method: PaymentMethod | null } | null;
}

/** POST cancellation (RN-PLA-040, 041): what was paid splits into refund and retention. */
export interface PlanCancellationRequest {
  version: number;
  reason: string | null;
  refund_cents: number;
  refunded_on: string | null;
  refund_method: PaymentMethod | null;
  retained_cents: number;
  retention_reason: string | null;
}

/** GET patients/{patient}/receivables: what the patient owes, plan by plan (TP-3; overdue as RN-FIN-020). */
export interface PatientReceivables {
  patient_id: string;
  open_cents: number;
  overdue_cents: number;
  overdue_installments: number;
  defaulting: boolean;
  plans: { plan_id: string; number: string; approved_on: string; total_cents: number; paid_cents: number; open_cents: number; overdue_cents: number; settled: boolean; cancelled: boolean }[];
}

export type PlanAccountStatus = 'open' | 'settled' | 'overdue';

/** The filters of GET plan-accounts, always applied together (RN-FIN-023, D-052); dates without `period` mean the due date. */
export interface PlanAccountFilters {
  status?: PlanAccountStatus;
  period?: 'due' | 'paid';
  from?: string;
  to?: string;
  patient_id?: string;
  number?: string;
  price_table_id?: string;
  responsible_id?: string;
  q?: string;
  page?: number;
}

/** An approved plan in the list of accounts to receive; `received_cents` only with a period of payments (T-288), `due_cents` only with one of due dates (T-333). */
export interface PlanAccountSummary {
  plan_id: string;
  number: string;
  patient: { id: string; name: string | null };
  responsible: { id: string; name: string | null };
  price_table: { id: string; name: string | null };
  approved_on: string;
  total_cents: number;
  paid_cents: number;
  open_cents: number;
  overdue_cents: number;
  /** How many installments are late. */
  overdue_installments: number;
  /** What is still to pay of the installments due in the period. */
  due_cents: number | null;
  received_cents: number | null;
  settled: boolean;
  /** The day of the last payment, once settled. */
  settled_on: string | null;
  overdue: boolean;
  /** The earliest due date with a balance: of an overdue account, since when it is late. */
  next_due_date: string | null;
  installments_count: number;
  paid_installments: number;
}

/** GET plan-accounts (TP-3b): `counts` ignores the situation, `totals` follows every filter. */
export interface PlanAccountPage {
  data: PlanAccountSummary[];
  counts: { all: number; open: number; settled: number; overdue: number };
  totals: { count: number; total_cents: number; paid_cents: number; open_cents: number; overdue_cents: number; due_cents: number | null; received_cents: number | null };
  meta: { page: number; per_page: number; pages: number };
}

/** The financial numbers of the dashboard (RN-REL-003 to 005); `responsible_id` null is the whole clinic. */
export interface DashboardFinancial {
  responsible_id: string | null;
  received: { from: string; to: string; cents: number; refunded_cents: number; previous: { from: string; to: string; cents: number } };
  due_today_cents: number;
  due_next_days: { from: string; to: string; cents: number };
  overdue: { cents: number; installments: number; patients: number };
}

/** GET dashboard (R-1): `professional_id` null is the whole clinic; `financial` null is for whoever may not see it. */
export interface Dashboard {
  date: string;
  generated_at: string;
  professional_id: string | null;
  agenda: {
    appointments: number;
    missed: number;
    patients_to_return: number;
    return_months: number;
    by_professional: { professional: { id: string; name: string | null }; appointments: number; missed: number }[];
  };
  financial: DashboardFinancial | null;
}

/** The reports of the clinic (RN-REL-020 to 024), as the audit and the saved filters name them. */
export type ReportKey = 'overdue' | 'payments' | 'birthdays' | 'patients_to_return' | 'attended_patients';

/** The filters of the reports; each report takes its own (R-2, R-3). `generation` comes back when turning pages (RN-REL-025). */
export interface ReportFilters {
  from?: string;
  to?: string;
  responsible?: string;
  price_table_id?: string;
  payment_method?: string;
  professional_id?: string;
  insurance?: string;
  months?: number;
  page?: number;
  generation?: string;
}

export interface ReportMeta {
  page: number;
  per_page: number;
  pages: number;
  rows: number;
  generation_id: string;
}

export interface NamedRef {
  id: string;
  name: string | null;
}

/** A plan with overdue installments (RN-REL-020); `patient.overdue_cents` sums the plans of the patient. */
export interface OverdueLine {
  patient: NamedRef & { masked_cpf: string | null; mobile: string | null; overdue_cents: number };
  plan: { id: string; number: string };
  responsible: NamedRef;
  price_table: NamedRef;
  overdue_cents: number;
  days_overdue: number;
  installments: { number: number; due_date: string; days_overdue: number; balance_cents: number; payment_method: string }[];
}

export interface OverdueReport {
  data: OverdueLine[];
  totals: { cents: number; installments: number; plans: number; patients: number };
  responsible_id: string | null;
  meta: ReportMeta;
}

/** GET reports/payments (RN-REL-024); a removed patient comes without the name (T-316). */
export interface PaymentsReport {
  data: {
    id: string;
    paid_on: string;
    patient: NamedRef & { removed: boolean };
    plan: { id: string; number: string };
    installment_number: number;
    payment_method: string;
    responsible: NamedRef;
    amount_cents: number;
  }[];
  totals: { payments: number; cents: number; refunded_cents: number };
  by_method: { payment_method: string; payments: number; cents: number }[];
  by_responsible: { responsible: NamedRef; payments: number; cents: number }[];
  responsible_id: string | null;
  meta: ReportMeta;
}

export interface BirthdaysReport {
  data: {
    patient: NamedRef;
    birthday_on: string;
    turns: number;
    mobile: string | null;
    insurance: NamedRef | null;
    reference_dentist: NamedRef | null;
    minor: boolean;
    guardian_name: string | null;
  }[];
  totals: { patients: number };
  meta: ReportMeta;
}

export interface PatientsToReturnReport {
  data: { patient: NamedRef; mobile: string | null; professional: NamedRef; last_attended_on: string }[];
  totals: { patients: number };
  meta: ReportMeta;
}

/** GET reports/attended-patients (RN-REL-023); `items` is null for whoever lacks plans.view. */
export interface AttendedPatientsReport {
  data: {
    patient: NamedRef;
    mobile: string | null;
    professional: NamedRef;
    appointments: number;
    last_attended_on: string;
    items: { plan_id: string; plan_number: string; description: string; units: number }[] | null;
  }[];
  totals: { lines: number; patients: number; appointments: number };
  meta: ReportMeta;
}

export type ReportFormat = 'pdf' | 'print' | 'csv';
export type PageOrientation = 'portrait' | 'landscape';
export type RelativePeriod = 'current_month' | 'previous_month' | 'last_30_days';

/** A saved filter (RN-REL-026): `filters` open the report today; `dropped` names the criteria that no longer exist. */
export interface SavedFilter {
  id: string;
  report: ReportKey;
  name: string;
  orientation: PageOrientation;
  period: RelativePeriod | null;
  filters: ReportFilters;
  dropped: string[];
}

export type SavedFilterInput = Omit<ReportFilters, 'page' | 'generation'> & { report: ReportKey; name: string; orientation: PageOrientation; period?: RelativePeriod };

/** One of the last reports the user generated (RN-REL-026). */
export interface RecentReport {
  report: ReportKey;
  format: ReportFormat | 'screen';
  rows: number;
  generated_at: string;
  filters: ReportFilters;
  dropped: string[];
}

/** An item to save (T-271): an existing one by id, a new one by procedure_id; omitted values stay. */
export interface TreatmentPlanItemInput {
  id?: string;
  procedure_id?: string;
  description?: string | null;
  unit_price_cents?: number | null;
  quantity?: number | null;
  teeth?: number[];
  region?: PlanRegion | null;
  faces?: PlanFace[];
}

/** What creates or saves a draft (T-271): notes, discount and items are replaced; omitted terms stay. */
export interface TreatmentPlanInput {
  responsible_id?: string | null;
  price_table_id?: string | null;
  plan_date?: string | null;
  notes?: string | null;
  validity_days?: number | null;
  discount?: PlanDiscount | null;
  items?: TreatmentPlanItemInput[];
}

type PatientPath = PathParams<{ patient: string }>;
type UserPath = PathParams<{ user: string }>;
type InvitationPath = PathParams<{ invitation: string }>;
type AppointmentPath = PathParams<{ appointment: string }>;
type ProfessionalPath = PathParams<{ professional: string }>;
type HolidayPath = PathParams<{ holiday: string }>;
type NotePath = PathParams<{ note: string }>;
type CategoryPath = PathParams<{ category: string }>;
type PrescriptionTemplatePath = PathParams<{ template: string }>;
type AnamnesisPath = PathParams<{ anamnesis: string }>;
type LinkPath = PathParams<{ link: string }>;
type GroupPath = PathParams<{ group: string }>;
type GroupExamPath = PathParams<{ group: string; exam: string }>;
type RequestPath = PathParams<{ request: string }>;
type CertificatePath = PathParams<{ certificate: string }>;
type PrescriptionPath = PathParams<{ prescription: string }>;
type PlanPath = PathParams<{ plan: string }>;
type ProposalQuery = { installments_count?: number; first_due_date?: string; payment_method?: PaymentMethod };
type ProposalParams = { query?: ProposalQuery; header?: never; path: { plan: string }; cookie?: never };
type InstallmentPath = PathParams<{ plan: string; installment: string }>;
type PaymentPath = PathParams<{ plan: string; payment: string }>;
type PlanItemPath = PathParams<{ plan: string; item: string }>;
type ExecutionPath = PathParams<{ plan: string; execution: string }>;
/** A PDF answer (ADR-0008): read it with parseAs: 'blob'. */
type Pdf = { headers: Record<string, unknown>; content: { 'application/pdf': Blob } };
type ReportParams = QueryParams<ReportFilters>;
/** The file of a report: the PDF, or the CSV with the same shape of answer. */
type ReportFileParams = QueryParams<ReportFilters & { format: ReportFormat; orientation?: PageOrientation }>;
type SavedFilterPath = PathParams<{ filter: string }>;
type FiscalNotePath = PathParams<{ invoice: string; kind: 'pdf' | 'xml' }>;
type FilePath = PathParams<{ file: string }>;
type ProcedureGroupPath = PathParams<{ group: string }>;
type ProcedurePath = PathParams<{ procedure: string }>;
type PriceTablePath = PathParams<{ table: string }>;
type PricePath = PathParams<{ table: string; procedure: string }>;
type ProceduresQuery = QueryParams<{ q?: string; group_id?: string; inactive?: '1'; table_id?: string }>;
type NoteAppointmentsParams = { query: { date: string }; header?: never; path: { patient: string }; cookie?: never };
type HolidaysParams = QueryParams<{ from: string; to: string }>;
type WaitlistPath = PathParams<{ waitlistRequest: string }>;
type SideBySideParams = QueryParams<{ date: string; 'professionals[]': string[] }>;
type SearchParams = { query: { q: string }; header?: never; path: { professional: string }; cookie?: never };
type MatchesParams = { query: { date: string; start: string; end: string }; header?: never; path: { professional: string }; cookie?: never };
type AgendaDaysParams = { query: { from: string; to: string }; header?: never; path: { professional: string }; cookie?: never };

type Get<R, P = NoParams> = { parameters: P; requestBody?: never; responses: R };
type Send<B, R, P = NoParams> = { parameters: P; requestBody: Body<B>; responses: R };
type Bare<R, P = NoParams> = { parameters: P; requestBody?: never; responses: R };
/** One file in "file", multipart (ADR-0017 §2); openapi-fetch sends a FormData as it is. */
type Upload<R, P = NoParams> = { parameters: P; requestBody: { content: { 'multipart/form-data': FormData } }; responses: R };

/** A plan of the public site (RN-ASS-003); a null limit has no limit. */
export interface SitePlan {
  plan_id: string;
  name: string;
  description: string;
  price_cents: number;
  billing_period: 'monthly' | 'yearly';
  max_professionals: number | null;
  max_users: number | null;
  max_exam_storage_gb: number | null;
}

/** GET /public/plans: the plans, cheapest first, the legal texts in force and the e-mail of the support, if any. */
export interface SitePlans {
  data: SitePlan[];
  meta: { terms_version: string; privacy_version: string; support_email: string | null };
}

export type SignupAddress = ClinicAddress;

/** POST /public/signups: a request, without a password (RN-ASS-020). */
export interface SignupInput {
  plan_id: string;
  contractor_type: ContractorType;
  legal_name: string;
  document: string;
  municipal_registration: string | null;
  trade_name: string;
  commercial_phone: string;
  /** Null: the e-mail of the titular. */
  invoice_email: string | null;
  fiscal_address: SignupAddress;
  commercial_address: SignupAddress;
  titular: { name: string; email: string; mobile: string };
  terms_version: string;
  privacy_version: string;
  captcha: CaptchaAnswer;
}

/** `emailed` is false when the link did not go out (RN-NOT-006). */
export interface SignupReceipt {
  signup_id: string;
  email: string;
  emailed: boolean;
}

export interface ApiPaths {
  '/public/plans': { parameters: NoParams; get: Get<{ 200: Json<SitePlans> }> };
  '/public/captcha': { parameters: NoParams; get: Get<{ 200: Json<{ data: CaptchaChallenge }> }> };
  '/public/signups': { parameters: NoParams; post: Send<SignupInput, { 201: Json<{ data: SignupReceipt }> }> };
  '/public/signups/confirmation': { parameters: NoParams; post: Send<{ signup_id: string; token: string }, { 204: Empty }> };
  '/public/signups/confirmation-email': { parameters: NoParams; post: Send<{ signup_id: string }, { 200: Json<{ data: { emailed: boolean } }> }> };
  '/me': { parameters: NoParams; get: Get<{ 200: Json<CurrentUserResponse> }> };
  '/clinic': { parameters: NoParams; get: Get<{ 200: Json<{ data: ClinicData }> }>; put: Send<UpdateClinicDataRequest, { 204: Empty }> };
  '/clinic/logo': { parameters: NoParams; post: Upload<{ 200: Json<{ data: ClinicLogo }> }>; delete: Bare<{ 204: Empty }> };
  '/clinic/logo/link': { parameters: NoParams; get: Get<{ 200: Json<{ data: FileLink }> }> };
  '/clinic/document-settings': { parameters: NoParams; put: Send<{ paper_size: PaperSize }, { 200: Json<{ data: { paper_size: PaperSize } }> }> };
  '/auth/logout': { parameters: NoParams; post: Bare<{ 204: Empty }> };
  '/auth/captcha': { parameters: NoParams; get: Get<{ 200: Json<{ data: CaptchaChallenge }> }> };
  '/auth/login': { parameters: NoParams; post: Send<LoginRequest, { 204: Empty }> };
  '/auth/password/forgot': { parameters: NoParams; post: Send<{ email: string }, { 202: Empty }> };
  '/auth/password/inspect': { parameters: NoParams; post: Send<{ token: string }, { 200: Json<{ data: { name: string } }> }> };
  '/auth/password/reset': { parameters: NoParams; post: Send<AcceptInvitationRequest, { 204: Empty }> };
  '/invitations/inspect': { parameters: NoParams; post: Send<{ token: string }, { 200: Json<{ data: InvitationView }> }> };
  '/permissions': { parameters: NoParams; get: Get<{ 200: Json<{ data: PermissionArea[] }> }> };
  '/me/password': { parameters: NoParams; put: Send<ChangePasswordRequest, { 204: Empty }> };
  '/me/permissions': { parameters: NoParams; get: Get<{ 200: Json<{ data: string[] }> }> };
  '/users': { parameters: NoParams; get: Get<{ 200: Json<{ data: { users: Member[]; invitations: PendingInvitation[] } }> }> };
  '/users/{user}': { parameters: UserPath; delete: Bare<{ 204: Empty }, UserPath> };
  '/users/{user}/reactivation': { parameters: UserPath; post: Bare<{ 204: Empty }, UserPath> };
  '/users/invitations': { parameters: NoParams; post: Send<InviteUserRequest, { 201: Json<{ data: SentInvitation }> }> };
  '/users/invitations/{invitation}': { parameters: InvitationPath; delete: Bare<{ 204: Empty }, InvitationPath> };
  '/users/invitations/{invitation}/resend': { parameters: InvitationPath; post: Bare<{ 201: Json<{ data: SentInvitation }> }, InvitationPath> };
  '/users/{user}/permissions': {
    parameters: UserPath;
    get: Get<{ 200: Json<{ data: UserPermissions }> }, UserPath>;
    put: Send<{ permissions: string[] }, { 204: Empty }, UserPath>;
  };
  '/users/{user}/kind': { parameters: UserPath; put: Send<ChangeKindRequest, { 204: Empty }, UserPath> };
  '/users/{user}/profile': { parameters: UserPath; put: Send<UpdateProfileRequest, { 204: Empty }, UserPath> };
  '/professionals': { parameters: NoParams; get: Get<{ 200: Json<{ data: Professional[] }> }> };
  '/patients': {
    parameters: QueryParams<{ q?: string; cursor?: string }>;
    get: Get<{ 200: Json<PatientPage> }, QueryParams<{ q?: string; cursor?: string }>>;
    post: Send<PatientInput, { 201: Json<{ data: { patient_id: string } }> }>;
  };
  '/patients/autocomplete': { parameters: QueryParams<{ q: string }>; get: Get<{ 200: Json<{ data: PatientSummary[] }> }, QueryParams<{ q: string }>> };
  '/patients/{patient}': {
    parameters: PatientPath;
    get: Get<{ 200: Json<{ data: Patient }> }, PatientPath>;
    put: Send<PatientInput & { version: number }, { 204: Empty }, PatientPath>;
    delete: Bare<{ 204: Empty }, PatientPath>;
  };
  '/agendas/{professional}/days': { parameters: AgendaDaysParams; get: Get<{ 200: Json<{ data: AgendaDays }> }, AgendaDaysParams> };
  '/agenda-preferences': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: AgendaPreferences }> }>;
    put: Send<AgendaPreferences, { 200: Json<{ data: AgendaPreferences }> }>;
  };
  '/agendas': { parameters: SideBySideParams; get: Get<{ 200: Json<{ data: AgendasSideBySide }> }, SideBySideParams> };
  '/agendas/{professional}/appointments': {
    parameters: ProfessionalPath;
    get: Get<{ 200: Json<{ data: { upcoming: FoundAppointment[]; past: FoundAppointment[] } }> }, SearchParams>;
    post: Send<ScheduleAppointmentInput, { 201: Json<{ data: Appointment }> }, ProfessionalPath>;
  };
  '/agendas/{professional}/appointment-series/preview': {
    parameters: ProfessionalPath;
    post: Send<AppointmentSeriesInput, { 200: Json<{ data: SeriesPreview }> }, ProfessionalPath>;
  };
  '/agendas/{professional}/appointment-series': {
    parameters: ProfessionalPath;
    post: Send<AppointmentSeriesInput, { 201: Json<{ data: Appointment[]; skipped: SeriesDate[] }> }, ProfessionalPath>;
  };
  '/agendas/{professional}/blocks': {
    parameters: ProfessionalPath;
    post: Send<AgendaBlockInput, { 201: Json<{ data: AgendaBlock; affected: AffectedAppointment[] }> }, ProfessionalPath>;
  };
  '/appointments/{appointment}': { parameters: AppointmentPath; get: Get<{ 200: Json<{ data: Appointment }> }, AppointmentPath> };
  '/appointments/{appointment}/time': {
    parameters: AppointmentPath;
    put: Send<{ version: number; date: string; start: string; end: string; confirmations?: string[] }, { 200: Json<{ data: Appointment }> }, AppointmentPath>;
  };
  '/appointments/{appointment}/status': {
    parameters: AppointmentPath;
    put: Send<{ version: number; status: AppointmentStatus; reason?: string | null }, { 200: Json<{ data: Appointment }> }, AppointmentPath>;
  };
  '/appointments/{appointment}/reminder': { parameters: AppointmentPath; put: Send<{ version: number; done: boolean }, { 200: Json<{ data: Appointment }> }, AppointmentPath> };
  '/appointments/{appointment}/note': { parameters: AppointmentPath; put: Send<{ version: number; note: string | null }, { 200: Json<{ data: Appointment }> }, AppointmentPath> };
  '/waitlist': {
    parameters: QueryParams<{ patient_id?: string }>;
    get: Get<{ 200: Json<{ data: WaitlistRequest[] }> }, QueryParams<{ patient_id?: string }>>;
    post: Send<WaitlistRequestInput, { 201: Json<{ data: WaitlistRequest }> }>;
  };
  '/waitlist/{waitlistRequest}': { parameters: WaitlistPath; put: Send<WaitlistRequestInput & { version: number }, { 200: Json<{ data: WaitlistRequest }> }, WaitlistPath> };
  '/waitlist/{waitlistRequest}/close': { parameters: WaitlistPath; post: Send<{ version: number }, { 200: Json<{ data: WaitlistRequest }> }, WaitlistPath> };
  '/agendas/{professional}/waitlist-matches': { parameters: MatchesParams; get: Get<{ 200: Json<{ data: WaitlistRequest[] }> }, MatchesParams> };
  '/agendas/{professional}/working-hours': {
    parameters: ProfessionalPath;
    get: Get<{ 200: Json<{ data: { current: WorkingHoursGrid; scheduled: WorkingHoursGrid[] } }> }, ProfessionalPath>;
    put: Send<WorkingHoursInput, { 200: Json<{ data: { affected: AffectedAppointment[] } }> }, ProfessionalPath>;
  };
  '/holidays': { parameters: HolidaysParams; get: Get<{ 200: Json<{ data: HolidayDay[] }> }, HolidaysParams> };
  '/clinic-holidays': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: ClinicHoliday[] }> }>;
    post: Send<ClinicHolidayInput, { 201: Json<{ data: ClinicHoliday; affected: AffectedAppointment[] }> }>;
  };
  '/clinic-holidays/{holiday}': { parameters: HolidayPath; delete: Bare<{ 204: Empty }, HolidayPath> };
  '/removed-professional-appointments': { parameters: NoParams; get: Get<{ 200: Json<{ data: RemovedProfessionalAppointments[] }> }> };
  '/patients/{patient}/clinical-notes': {
    parameters: PatientPath;
    get: Get<{ 200: Json<{ data: ClinicalNote[] }> }, PatientPath>;
    post: Send<RecordClinicalNoteInput, { 201: Json<{ data: ClinicalNote }> }, PatientPath>;
  };
  '/patients/{patient}/clinical-notes/appointments': { parameters: NoteAppointmentsParams; get: Get<{ 200: Json<{ data: NoteAppointment[] }> }, NoteAppointmentsParams> };
  '/clinical-notes/{note}': { parameters: NotePath; put: Send<CorrectClinicalNoteInput, { 200: Json<{ data: ClinicalNote }> }, NotePath> };
  '/clinical-notes/{note}/annul': { parameters: NotePath; post: Send<{ version: number; reason: string }, { 200: Json<{ data: ClinicalNote }> }, NotePath> };
  '/clinical-notes/{note}/addenda': { parameters: NotePath; post: Send<{ text: string }, { 201: Json<{ data: ClinicalNote }> }, NotePath> };
  '/note-templates': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: NoteTemplateCategory[] }> }>;
    post: Send<NoteTemplateCategoryInput, { 201: Json<{ data: NoteTemplateCategory }> }>;
  };
  '/note-templates/{category}': {
    parameters: CategoryPath;
    put: Send<NoteTemplateCategoryInput & { version: number }, { 200: Json<{ data: NoteTemplateCategory }> }, CategoryPath>;
    delete: Send<{ version: number }, { 204: Empty }, CategoryPath>;
  };
  '/prescription-templates': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: PrescriptionTemplate[] }> }>;
    post: Send<PrescriptionTemplateInput, { 201: Json<{ data: PrescriptionTemplate }> }>;
  };
  '/prescription-templates/{template}': {
    parameters: PrescriptionTemplatePath;
    put: Send<PrescriptionTemplateInput & { version: number }, { 200: Json<{ data: PrescriptionTemplate }> }, PrescriptionTemplatePath>;
    delete: Send<{ version: number }, { 204: Empty }, PrescriptionTemplatePath>;
  };
  '/procedure-groups': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: ProcedureGroup[] }> }>;
    post: Send<{ name: string }, { 201: Json<{ data: ProcedureGroup }> }>;
  };
  '/procedure-groups/{group}': {
    parameters: ProcedureGroupPath;
    put: Send<{ version: number; name: string }, { 200: Json<{ data: ProcedureGroup }> }, ProcedureGroupPath>;
    delete: Send<{ version: number }, { 204: Empty }, ProcedureGroupPath>;
  };
  '/procedures': {
    parameters: ProceduresQuery;
    get: Get<{ 200: Json<{ data: CatalogProcedure[] }> }, ProceduresQuery>;
    post: Send<CatalogProcedureInput, { 201: Json<{ data: CatalogProcedure }> }>;
  };
  '/procedures/{procedure}': {
    parameters: ProcedurePath;
    put: Send<CatalogProcedureInput & { version: number; active: boolean }, { 200: Json<{ data: CatalogProcedure }> }, ProcedurePath>;
    delete: Send<{ version: number }, { 204: Empty }, ProcedurePath>;
  };
  '/price-tables': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: PriceTable[] }> }>;
    post: Send<{ name: string }, { 201: Json<{ data: PriceTable }> }>;
  };
  '/price-tables/{table}': {
    parameters: PriceTablePath;
    put: Send<{ version: number; name: string; active: boolean }, { 200: Json<{ data: PriceTable }> }, PriceTablePath>;
    delete: Send<{ version: number }, { 204: Empty }, PriceTablePath>;
  };
  '/price-tables/{table}/prices/{procedure}': {
    parameters: PricePath;
    put: Send<{ price_cents: number | null }, { 200: Json<{ data: { table_id: string; procedure_id: string; price_cents: number | null } }> }, PricePath>;
  };
  '/price-tables/{table}/adjustments/preview': {
    parameters: PriceTablePath;
    post: Send<AdjustmentPreviewInput, { 200: Json<{ data: AdjustmentPreview }> }, PriceTablePath>;
  };
  '/price-tables/{table}/adjustments': {
    parameters: PriceTablePath;
    post: Send<{ percent: string; items: Pick<AdjustmentItem, 'procedure_id' | 'before_cents' | 'after_cents'>[] }, { 200: Json<{ data: { table_id: string; percent: string; adjusted: number } }> }, PriceTablePath>;
  };
  '/exam-groups': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: ExamGroup[] }> }>;
    post: Send<{ name: string }, { 201: Json<{ data: ExamGroup }> }>;
  };
  '/exam-groups/{group}': {
    parameters: GroupPath;
    put: Send<{ version: number; name: string }, { 200: Json<{ data: ExamGroup }> }, GroupPath>;
    delete: Send<{ version: number }, { 204: Empty }, GroupPath>;
  };
  '/exam-groups/{group}/exams': { parameters: GroupPath; post: Send<{ version: number; name: string }, { 201: Json<{ data: ExamGroup }> }, GroupPath> };
  '/exam-groups/{group}/exams/{exam}': {
    parameters: GroupExamPath;
    put: Send<{ version: number; name: string; active: boolean }, { 200: Json<{ data: ExamGroup }> }, GroupExamPath>;
  };
  '/patients/{patient}/exam-requests': {
    parameters: PatientPath;
    get: Get<{ 200: Json<{ data: ExamRequest[] }> }, PatientPath>;
    post: Send<ExamRequestInput, { 201: Json<{ data: ExamRequest }> }, PatientPath>;
  };
  '/exam-requests/{request}/pdf': { parameters: RequestPath; get: Get<{ 200: Pdf }, RequestPath> };
  '/patients/{patient}/certificates': {
    parameters: PatientPath;
    get: Get<{ 200: Json<{ data: Certificate[] }> }, PatientPath>;
    post: Send<CertificateInput, { 201: Json<{ data: Certificate }> }, PatientPath>;
  };
  '/certificates/{certificate}': {
    parameters: CertificatePath;
    get: Get<{ 200: Json<{ data: Certificate }> }, CertificatePath>;
    put: Send<CertificateInput & { version: number }, { 200: Json<{ data: Certificate }> }, CertificatePath>;
    delete: Send<{ version: number }, { 204: Empty }, CertificatePath>;
  };
  '/certificates/{certificate}/issue': { parameters: CertificatePath; post: Send<{ version: number }, { 200: Json<{ data: Certificate }> }, CertificatePath> };
  '/certificates/{certificate}/annul': { parameters: CertificatePath; post: Send<{ version: number; reason: string }, { 200: Json<{ data: Certificate }> }, CertificatePath> };
  '/certificates/{certificate}/pdf': { parameters: CertificatePath; get: Get<{ 200: Pdf }, CertificatePath> };
  '/patients/{patient}/prescriptions': {
    parameters: PatientPath;
    get: Get<{ 200: Json<{ data: Prescription[] }> }, PatientPath>;
    post: Send<PrescriptionInput, { 201: Json<{ data: Prescription }> }, PatientPath>;
  };
  '/prescriptions/{prescription}': {
    parameters: PrescriptionPath;
    get: Get<{ 200: Json<{ data: Prescription }> }, PrescriptionPath>;
    put: Send<PrescriptionInput & { version: number }, { 200: Json<{ data: Prescription }> }, PrescriptionPath>;
    delete: Send<{ version: number }, { 204: Empty }, PrescriptionPath>;
  };
  '/prescriptions/{prescription}/issue': { parameters: PrescriptionPath; post: Send<{ version: number }, { 200: Json<{ data: Prescription }> }, PrescriptionPath> };
  '/prescriptions/{prescription}/annul': { parameters: PrescriptionPath; post: Send<{ version: number; reason: string }, { 200: Json<{ data: Prescription }> }, PrescriptionPath> };
  '/prescriptions/{prescription}/pdf': { parameters: PrescriptionPath; get: Get<{ 200: Pdf }, PrescriptionPath> };
  '/exam-requests/{request}': {
    parameters: RequestPath;
    get: Get<{ 200: Json<{ data: ExamRequest }> }, RequestPath>;
    delete: Send<{ version: number }, { 204: Empty }, RequestPath>;
  };
  '/exam-requests/{request}/annul': { parameters: RequestPath; post: Send<{ version: number; reason: string }, { 200: Json<{ data: ExamRequest }> }, RequestPath> };
  '/exam-requests/{request}/files': { parameters: RequestPath; post: Upload<{ 201: Json<{ data: ExamRequest }> }, RequestPath> };
  '/exam-files/{file}/link': { parameters: FilePath; get: Get<{ 200: Json<{ data: FileLink }> }, FilePath> };
  '/exam-files/{file}': { parameters: FilePath; delete: Bare<{ 200: Json<{ data: ExamRequest }> }, FilePath> };
  '/exam-storage': { parameters: NoParams; get: Get<{ 200: Json<{ data: ExamStorage }> }> };
  '/subscription/usage': { parameters: NoParams; get: Get<{ 200: Json<{ data: PlanUsage }> }> };
  '/subscription': { parameters: NoParams; get: Get<{ 200: Json<{ data: ClinicSubscription | null }> }> };
  '/subscription/status': { parameters: NoParams; get: Get<{ 200: Json<{ data: SubscriptionStatus }> }> };
  '/subscription/invoices': { parameters: NoParams; get: Get<{ 200: Json<{ data: ClinicInvoice[] }> }> };
  '/subscription/invoices/{invoice}/fiscal-note/{kind}/link': { parameters: FiscalNotePath; get: Get<{ 200: Json<{ data: FileLink }> }, FiscalNotePath> };
  '/subscription/plan-changes': {
    parameters: NoParams;
    get: Get<{ 200: Json<{ data: PlanChange[] }> }>;
    post: Send<{ plan_id: string }, { 201: Json<{ data: { request_id: string } }> }>;
  };
  '/invitations/accept': { parameters: NoParams; post: Send<AcceptInvitationRequest, { 201: Json<{ data: { user_id: string } }> }> };
  '/patients/{patient}/anamnesis': {
    parameters: PatientPath;
    get: Get<{ 200: Json<{ data: PatientAnamnesis }> }, PatientPath>;
    post: Send<AnamnesisInput, { 201: Json<{ data: AnamnesisVersion }> }, PatientPath>;
  };
  '/anamnesis/{anamnesis}': { parameters: AnamnesisPath; get: Get<{ 200: Json<{ data: AnamnesisVersion }> }, AnamnesisPath> };
  '/anamnesis/{anamnesis}/review': { parameters: AnamnesisPath; post: Bare<{ 200: Json<{ data: AnamnesisVersion }> }, AnamnesisPath> };
  '/anamnesis-questionnaire': {
    parameters: QueryParams<{ version?: number }>;
    get: Get<{ 200: Json<{ data: AnamnesisQuestionnaire }> }, QueryParams<{ version?: number }>>;
  };
  '/patients/{patient}/anamnesis-links': { parameters: PatientPath; post: Send<{ send_email: boolean }, { 201: Json<{ data: IssuedAnamnesisLink }> }, PatientPath> };
  '/anamnesis-links/{link}/revoke': { parameters: LinkPath; post: Bare<{ 204: Empty }, LinkPath> };
  '/anamnesis-link/inspect': { parameters: NoParams; post: Send<{ token: string }, { 200: Json<{ data: AnamnesisLinkPage }> }> };
  '/anamnesis-link/submit': {
    parameters: NoParams;
    post: Send<AnamnesisInput & { token: string }, { 201: Json<{ data: { first_name: string; clinic_name: string } }> }>;
  };
  '/dashboard': { parameters: QueryParams<{ professional?: string }>; get: Get<{ 200: Json<{ data: Dashboard }> }, QueryParams<{ professional?: string }>> };
  '/reports/overdue': { parameters: ReportParams; get: Get<{ 200: Json<OverdueReport> }, ReportParams> };
  '/reports/overdue/export': { parameters: ReportFileParams; get: Get<{ 200: Pdf }, ReportFileParams> };
  '/reports/payments': { parameters: ReportParams; get: Get<{ 200: Json<PaymentsReport> }, ReportParams> };
  '/reports/payments/export': { parameters: ReportFileParams; get: Get<{ 200: Pdf }, ReportFileParams> };
  '/reports/birthdays': { parameters: ReportParams; get: Get<{ 200: Json<BirthdaysReport> }, ReportParams> };
  '/reports/birthdays/export': { parameters: ReportFileParams; get: Get<{ 200: Pdf }, ReportFileParams> };
  '/reports/patients-to-return': { parameters: ReportParams; get: Get<{ 200: Json<PatientsToReturnReport> }, ReportParams> };
  '/reports/patients-to-return/export': { parameters: ReportFileParams; get: Get<{ 200: Pdf }, ReportFileParams> };
  '/reports/attended-patients': { parameters: ReportParams; get: Get<{ 200: Json<AttendedPatientsReport> }, ReportParams> };
  '/reports/attended-patients/export': { parameters: ReportFileParams; get: Get<{ 200: Pdf }, ReportFileParams> };
  '/recent-reports': { parameters: NoParams; get: Get<{ 200: Json<{ data: RecentReport[] }> }> };
  '/saved-filters': { parameters: NoParams; get: Get<{ 200: Json<{ data: SavedFilter[] }> }>; post: Send<SavedFilterInput, { 201: Json<{ data: SavedFilter }> }> };
  '/saved-filters/{filter}': {
    parameters: SavedFilterPath;
    put: Send<SavedFilterInput, { 200: Json<{ data: SavedFilter }> }, SavedFilterPath>;
    delete: Bare<{ 204: Empty }, SavedFilterPath>;
  };
  '/plan-accounts': { parameters: QueryParams<PlanAccountFilters>; get: Get<{ 200: Json<PlanAccountPage> }, QueryParams<PlanAccountFilters>> };
  '/patients/{patient}/treatment-plans': {
    parameters: PatientPath;
    get: Get<{ 200: Json<{ data: TreatmentPlan[] }> }, PatientPath>;
    post: Send<TreatmentPlanInput, { 201: Json<{ data: TreatmentPlan }> }, PatientPath>;
  };
  '/treatment-plans/{plan}': {
    parameters: PlanPath;
    get: Get<{ 200: Json<{ data: TreatmentPlan }> }, PlanPath>;
    put: Send<TreatmentPlanInput & { version: number }, { 200: Json<{ data: TreatmentPlan }> }, PlanPath>;
    delete: Send<{ version: number }, { 204: Empty }, PlanPath>;
  };
  '/treatment-plans/{plan}/refusal': { parameters: PlanPath; post: Send<{ version: number; reason?: string | null }, { 200: Json<{ data: TreatmentPlan }> }, PlanPath> };
  '/treatment-plans/{plan}/installment-proposal': { parameters: ProposalParams; get: Get<{ 200: Json<{ data: InstallmentProposal }> }, ProposalParams> };
  '/treatment-plans/{plan}/approval': { parameters: PlanPath; post: Send<PlanApprovalRequest, { 200: Json<{ data: TreatmentPlan }> }, PlanPath> };
  '/treatment-plans/{plan}/pdf': { parameters: ProposalParams; get: Get<{ 200: Pdf }, ProposalParams> };
  '/treatment-plans/{plan}/installments': { parameters: PlanPath; get: Get<{ 200: Json<{ data: PlanAccount }> }, PlanPath> };
  '/treatment-plans/{plan}/installments/{installment}': {
    parameters: InstallmentPath;
    patch: Send<{ version: number; due_date?: string; payment_method?: PaymentMethod }, { 200: Json<{ data: PlanAccount }> }, InstallmentPath>;
  };
  '/treatment-plans/{plan}/installments/{installment}/invoice': { parameters: InstallmentPath; put: Send<{ invoice_issued: boolean }, { 200: Json<{ data: PlanAccount }> }, InstallmentPath> };
  '/treatment-plans/{plan}/installments/{installment}/payments': {
    parameters: InstallmentPath;
    post: Send<{ paid_on: string | null; payment_method: PaymentMethod | null; amount_cents: number | null }, { 201: Json<{ data: PlanAccount }> }, InstallmentPath>;
  };
  '/treatment-plans/{plan}/payments/{payment}/reversal': { parameters: PaymentPath; post: Send<{ reason: string | null }, { 200: Json<{ data: PlanAccount }> }, PaymentPath> };
  '/treatment-plans/{plan}/payments/{payment}/receipt': { parameters: PaymentPath; get: Get<{ 200: Pdf }, PaymentPath> };
  '/patients/{patient}/receivables': { parameters: PatientPath; get: Get<{ 200: Json<{ data: PatientReceivables }> }, PatientPath> };
  '/treatment-plans/{plan}/items/{item}/executions': {
    parameters: PlanItemPath;
    post: Send<{ version: number; performed_on: string | null; professional_id: string | null }, { 201: Json<{ data: TreatmentPlan }> }, PlanItemPath>;
  };
  '/treatment-plans/{plan}/executions/{execution}': { parameters: ExecutionPath; delete: Send<{ version: number }, { 200: Json<{ data: TreatmentPlan }> }, ExecutionPath> };
  '/treatment-plans/{plan}/closure': { parameters: PlanPath; post: Send<{ version: number; reason: string | null }, { 200: Json<{ data: TreatmentPlan }> }, PlanPath> };
  '/treatment-plans/{plan}/cancellation': { parameters: PlanPath; post: Send<PlanCancellationRequest, { 200: Json<{ data: TreatmentPlan }> }, PlanPath> };
  '/treatment-plans/{plan}/amendment-preview': { parameters: PlanPath; post: Send<PlanAmendmentRequest, { 200: Json<{ data: AmendmentPreview }> }, PlanPath> };
  '/treatment-plans/{plan}/amendments': { parameters: PlanPath; post: Send<PlanAmendmentRequest, { 201: Json<{ data: TreatmentPlan }> }, PlanPath> };
}

/** Helpers kept for the next routes (requests with body and path parameters). */
export type { Body, Bare, Empty, Get, Json, NoParams, PathParams, QueryParams, Send, Upload };

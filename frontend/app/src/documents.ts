import type { Certificate, Prescription, PrescriptionTemplate } from '@odontoapp/api-client';
import { useQuery } from '@tanstack/react-query';
import { useApi } from './api';

/** Key of whoever drafts, issues and annuls prescriptions and certificates (D-085). */
export const CLINICAL_DOCUMENTS = 'clinical.documents';

export const PRESCRIPTION_TEMPLATES_KEY = ['prescription-templates'] as const;
export const certificatesKey = (patientId: string) => ['certificates', patientId] as const;
export const prescriptionsKey = (patientId: string) => ['prescriptions', patientId] as const;

/** The prescription templates of the clinic, by name (RN-PRO-040). */
export function usePrescriptionTemplates() {
  const api = useApi();

  return useQuery({
    queryKey: PRESCRIPTION_TEMPLATES_KEY,
    queryFn: async (): Promise<PrescriptionTemplate[]> => {
      const { data } = await api.GET('/prescription-templates');
      if (data === undefined) throw new Error('Resposta vazia dos modelos de receita.');

      return data.data;
    },
  });
}

/** The certificates of the patient, newest first (RN-PRO-043). */
export function useCertificates(patientId: string) {
  const api = useApi();

  return useQuery({
    queryKey: certificatesKey(patientId),
    queryFn: async (): Promise<Certificate[]> => {
      const { data } = await api.GET('/patients/{patient}/certificates', { params: { path: { patient: patientId } } });
      if (data === undefined) throw new Error('Resposta vazia dos atestados.');

      return data.data;
    },
  });
}

/** The prescriptions of the patient, newest first (RN-PRO-042). */
export function usePrescriptions(patientId: string) {
  const api = useApi();

  return useQuery({
    queryKey: prescriptionsKey(patientId),
    queryFn: async (): Promise<Prescription[]> => {
      const { data } = await api.GET('/patients/{patient}/prescriptions', { params: { path: { patient: patientId } } });
      if (data === undefined) throw new Error('Resposta vazia das receitas.');

      return data.data;
    },
  });
}

/**
 * Opens a PDF of the server in a new tab (ADR-0008). The tab opens at the
 * click, so the browser does not block it, and gets the file when it comes; on
 * a refusal (no CRO/UF, PDF service down) the tab closes and the error goes to
 * the screen. Without a tab (blocked), the PDF opens in this one.
 */
export async function openPdf(fetchPdf: () => Promise<Blob | undefined>): Promise<void> {
  const target = window.open('about:blank', '_blank');

  try {
    const pdf = await fetchPdf();
    if (pdf === undefined) throw new Error('Resposta vazia do PDF.');
    const url = URL.createObjectURL(pdf);

    if (target === null) {
      window.location.assign(url);
    } else {
      target.location.href = url;
    }

    // The tab has loaded the file by then; the link is not needed after.
    window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
  } catch (error) {
    target?.close();
    throw error;
  }
}

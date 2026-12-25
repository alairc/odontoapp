import { isApiError } from '@odontoapp/api-client';
import { fieldErrors } from './forms';
import { errorText } from './routes/PatientsPage';

/** "512 KB", "4,2 MB", "1,5 GB": base 1024, as the limits of RN-PRO-031 and D-082. */
export function formatBytes(bytes: number): string {
  const units = ['bytes', 'KB', 'MB', 'GB'] as const;
  let value = bytes;
  let unit = 0;

  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit++;
  }

  if (unit === 0) return bytes === 1 ? '1 byte' : `${bytes} bytes`;

  const rounded = value >= 100 || Number.isInteger(Math.round(value * 10) / 10) ? Math.round(value) : Math.round(value * 10) / 10;

  return `${rounded.toLocaleString('pt-BR')} ${units[unit]}`;
}

/** The body of an upload: the file in "file" (ADR-0017 §2). */
export function fileForm(file: File): FormData {
  const form = new FormData();
  form.append('file', file, file.name);

  return form;
}

/** The message of a refused upload: the violation of "file", or the problem itself. */
export function uploadError(error: unknown): string {
  return fieldErrors(error).file ?? (isApiError(error) ? error.violations[0]?.message : undefined) ?? errorText(error);
}

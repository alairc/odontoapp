import type { PaperSize } from '@odontoapp/api-client';
import { Card, ErrorBox } from '@odontoapp/ui';
import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { fieldErrors } from '../forms';
import { errorText } from './PatientsPage';

const OPTIONS: { size: PaperSize; label: string; description: string; ratio: string }[] = [
  { size: 'A5', label: 'A5 retrato', description: 'Meia folha. Padrão atual.', ratio: '148 / 210' },
  { size: 'A4', label: 'A4 retrato', description: 'Folha inteira.', ratio: '210 / 297' },
];

/**
 * The paper of every PDF of the clinic (prototype DadosClinica, RN-PRO-045,
 * D-085): A5 or A4, chosen by the titular. Like the logo, it is saved at once,
 * apart from the save bar of the page: it has its own route (T-235).
 */
export function DocumentPaperCard({ paperSize, editable, hasLogo, tradeName, onChanged }: { paperSize: PaperSize; editable: boolean; hasLogo: boolean; tradeName: string; onChanged: () => Promise<void> }) {
  const api = useApi();
  const [saved, setSaved] = useState(false);
  const change = useMutation({
    mutationFn: async (paper_size: PaperSize) => {
      await api.PUT('/clinic/document-settings', { body: { paper_size } });
    },
    onSuccess: async () => {
      await onChanged();
      setSaved(true);
    },
  });
  const shown = change.isPending && change.variables !== undefined ? change.variables : paperSize;
  const option = OPTIONS.find((candidate) => candidate.size === shown) ?? OPTIONS[0];

  return (
    <Card aria-labelledby="dc-impressao" className="flex flex-col gap-4 px-[22px] py-5">
      <div className="flex flex-col gap-0.5">
        <h2 id="dc-impressao" className="m-0 text-lg font-semibold tracking-[-0.01em]">
          Impressão de documentos
        </h2>
        <span className="text-[13px] leading-normal text-text-muted">Tamanho do papel das receitas, dos atestados e das solicitações de exame.</span>
      </div>
      <div className="flex flex-wrap items-start gap-6">
        <fieldset className="m-0 flex min-w-0 flex-[1_1_280px] flex-col gap-2.5 border-0 p-0">
          <legend className="sr-only">Tamanho do papel</legend>
          {OPTIONS.map((candidate) => {
            const selected = candidate.size === shown;

            return (
              <label
                key={candidate.size}
                className={`flex items-center gap-3 rounded-xl border px-4 py-3 ${selected ? 'border-primary bg-primary-soft' : 'border-border-input bg-surface'} ${editable ? 'cursor-pointer' : 'cursor-default'}`}
              >
                <input
                  type="radio"
                  name="papel"
                  value={candidate.size}
                  checked={selected}
                  disabled={!editable || change.isPending}
                  onChange={() => {
                    setSaved(false);
                    change.mutate(candidate.size);
                  }}
                  className="accent-primary"
                />
                <span className="flex flex-col gap-0.5">
                  <span className={`text-sm ${selected ? 'font-semibold text-primary-strong' : 'font-medium'}`}>{candidate.label}</span>
                  <span className="text-[13px] text-text-muted">{candidate.description}</span>
                </span>
              </label>
            );
          })}
        </fieldset>
        <figure className="m-0 flex w-[150px] shrink-0 flex-col items-center gap-2">
          <div aria-hidden="true" style={{ aspectRatio: option?.ratio }} className="flex w-full flex-col gap-1.5 rounded-md border border-[#D5DEE3] bg-surface p-2.5 shadow-soft">
            <span className="flex items-center gap-1.5">
              {hasLogo ? <span className="size-3.5 rounded-sm bg-primary-soft" /> : null}
              <span className="truncate text-[8px] font-semibold text-primary-strong">{tradeName}</span>
            </span>
            <span className="h-px bg-[#E3EAEE]" />
            {[90, 70, 80, 55].map((width) => (
              <span key={width} style={{ width: `${width}%` }} className="h-1 rounded-full bg-[#E3EAEE]" />
            ))}
            <span className="mt-auto h-px w-1/2 self-center bg-[#B9C6CF]" />
          </div>
          <figcaption className="text-center text-xs leading-snug text-text-muted">
            {shown === 'A5' ? 'Meia folha A5' : 'Folha A4'}
            {hasLogo ? ', com logotipo.' : ', só com o nome fantasia.'}
          </figcaption>
        </figure>
      </div>
      {saved && !change.isPending ? (
        <span role="status" className="text-[13px] font-medium text-success-strong">
          Salvo. Os próximos PDFs já saem em {paperSize}.
        </span>
      ) : null}
      {change.isError ? <ErrorBox title={fieldErrors(change.error)['paper_size'] ?? errorText(change.error)} /> : null}
    </Card>
  );
}

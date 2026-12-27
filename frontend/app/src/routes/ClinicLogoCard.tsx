import type { ClinicLogo } from '@odontoapp/api-client';
import { Button, Card, ErrorBox } from '@odontoapp/ui';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRef, useState } from 'react';
import { useApi } from '../api';
import { fileForm, uploadError } from '../files';

/** 2 MB (D-082): checked here too, so the image is not sent in vain. */
export const LOGO_MAX_BYTES = 2 * 1024 * 1024;

const LOGO_KEY = (id: string) => ['clinic-logo-link', id] as const;

/** The image of the logo, by a link of 5 minutes (ADR-0017 §3). */
function LogoImage({ logo, tradeName }: { logo: ClinicLogo; tradeName: string }) {
  const api = useApi();
  const link = useQuery({
    queryKey: LOGO_KEY(logo.id),
    staleTime: 4 * 60 * 1000,
    queryFn: async () => {
      const { data } = await api.GET('/clinic/logo/link');
      if (data === undefined) throw new Error('Resposta vazia do link do logotipo.');

      return data.data.url;
    },
  });

  return link.data === undefined ? (
    <span role="status" className="text-[13px] text-text-muted">
      {link.isError ? 'Não foi possível mostrar o logotipo.' : 'Carregando…'}
    </span>
  ) : (
    <img src={link.data} alt={`Logotipo de ${tradeName}`} className="max-h-full max-w-full object-contain" />
  );
}

/**
 * The logo of the clinic (prototype DadosClinica, D-082): the titular sends,
 * replaces or removes it at once; everyone sees it. PNG or JPEG up to 2 MB,
 * outside the quota of the exams.
 */
export function ClinicLogoCard({ logo, tradeName, editable, onChanged }: { logo: ClinicLogo | null; tradeName: string; editable: boolean; onChanged: () => Promise<void> }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const input = useRef<HTMLInputElement>(null);
  const [tooLarge, setTooLarge] = useState(false);
  const upload = useMutation({
    mutationFn: async (file: File) => {
      await api.POST('/clinic/logo', { body: fileForm(file) });
    },
    onSuccess: onChanged,
  });
  const remove = useMutation({
    mutationFn: async () => {
      await api.DELETE('/clinic/logo');
    },
    onSuccess: async () => {
      await onChanged();
      queryClient.removeQueries({ queryKey: ['clinic-logo-link'] });
    },
  });
  const failure = tooLarge ? 'O logotipo pode ter no máximo 2 MB.' : upload.isError ? uploadError(upload.error) : remove.isError ? uploadError(remove.error) : null;

  return (
    <Card aria-labelledby="dc-logotipo" className="flex flex-col gap-4 px-[22px] py-5">
      <div className="flex flex-col gap-0.5">
        <h2 id="dc-logotipo" className="m-0 text-lg font-semibold tracking-[-0.01em]">
          Logotipo
        </h2>
        <span className="text-[13px] leading-normal text-text-muted">Fica no cabeçalho das receitas, dos atestados e das solicitações de exame.</span>
      </div>
      <div className="flex flex-wrap items-center gap-4">
        <div className="flex h-[88px] w-[176px] shrink-0 items-center justify-center overflow-hidden rounded-xl border border-dashed border-[#B9C6CF] bg-[#FAFCFD] p-2 text-center">
          {logo === null ? <span className="text-[13px] leading-snug text-text-muted">Sem logotipo. Os documentos saem só com o nome fantasia.</span> : <LogoImage logo={logo} tradeName={tradeName} />}
        </div>
        {editable ? (
          <div className="flex flex-col gap-2">
            <span className="flex flex-wrap gap-2">
              <Button variant="secondary" busy={upload.isPending} onClick={() => input.current?.click()}>
                {logo === null ? 'Enviar imagem' : 'Trocar imagem'}
              </Button>
              {logo === null ? null : (
                <Button variant="secondary" className="border-[#E9B9B4] text-danger hover:bg-danger-soft" busy={remove.isPending} onClick={() => remove.mutate()}>
                  Remover
                </Button>
              )}
            </span>
            <span className="text-xs text-text-muted">PNG ou JPG, até 2 MB.</span>
            <input
              ref={input}
              type="file"
              accept="image/png,image/jpeg"
              aria-label="Imagem do logotipo"
              className="sr-only"
              onChange={(event) => {
                const file = event.target.files?.[0];
                event.target.value = '';
                if (file === undefined) return;
                upload.reset();
                remove.reset();
                setTooLarge(file.size > LOGO_MAX_BYTES);
                if (file.size <= LOGO_MAX_BYTES) upload.mutate(file);
              }}
            />
          </div>
        ) : null}
      </div>
      {failure === null ? null : <ErrorBox title={failure} />}
    </Card>
  );
}

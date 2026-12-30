import type { ExamFile, ExamGroup, ExamRequest, Patient } from '@odontoapp/api-client';
import { createMemoryHistory } from '@tanstack/react-router';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { formatBytes } from '../files';
import { bodyOf, fakeApi, JULIANA, MARIA, meResponse, problem } from '../fakeApi';
import { ALL_KEYS, MARIA_PRO, MARIANA_RECORD, RAFAEL } from './patientFixtures';

type Handlers = Parameters<typeof fakeApi>[0];

const CLINICAL = [...ALL_KEYS, 'clinical.view', 'clinical.write'];
const ID = MARIANA_RECORD.patient_id;
const NOW = new Date('2026-12-24T12:00:00Z');

const GROUPS: ExamGroup[] = [
  {
    id: '0193b4c2-0000-7000-8000-0000000e0001',
    name: 'Radiografias',
    version: 3,
    exams: [
      { id: '0193b4c2-0000-7000-8000-0000000e1001', name: 'Radiografia panorâmica', active: true },
      { id: '0193b4c2-0000-7000-8000-0000000e1002', name: 'Radiografia oclusal', active: false },
    ],
  },
  {
    id: '0193b4c2-0000-7000-8000-0000000e0002',
    name: 'Tomografia',
    version: 1,
    exams: [{ id: '0193b4c2-0000-7000-8000-0000000e1003', name: 'Tomografia de feixe cônico, região', active: true }],
  },
  { id: '0193b4c2-0000-7000-8000-0000000e0003', name: 'Cirúrgico', version: 1, exams: [] },
];

const PANORAMICA: ExamFile = {
  id: '0193b4c2-0000-7000-8000-0000000f0001',
  request_id: '0193b4c2-0000-7000-8000-0000000d0001',
  name: 'panoramica.jpg',
  type: 'jpeg',
  media_type: 'image/jpeg',
  size_bytes: 4404019,
  previewable: true,
  uploaded_by: JULIANA.id,
  uploaded_by_name: 'Juliana Prado',
  uploaded_at: '2026-12-03T13:00:00Z',
  may_remove: true,
};

const TOMOGRAFIA: ExamFile = {
  ...PANORAMICA,
  id: '0193b4c2-0000-7000-8000-0000000f0002',
  name: 'tomografia-36.dcm',
  type: 'dicom',
  media_type: 'application/dicom',
  size_bytes: 40579891,
  previewable: false,
};

const WITH_RESULTS: ExamRequest = {
  id: '0193b4c2-0000-7000-8000-0000000d0001',
  patient_id: ID,
  requester_id: MARIA.id,
  requester_name: 'Dra. Maria Teles',
  date: '2026-12-01',
  exams: [
    { id: '0193b4c2-0000-7000-8000-0000000e1001', name: 'Radiografia panorâmica' },
    { id: '0193b4c2-0000-7000-8000-0000000e1003', name: 'Tomografia de feixe cônico, região (36)' },
  ],
  note: 'Avaliar periápice do 36 antes da endodontia.',
  recorded_by: MARIA.id,
  recorded_by_name: 'Dra. Maria Teles',
  recorded_at: '2026-12-01T13:00:00Z',
  result_files: 2,
  files: [PANORAMICA, TOMOGRAFIA],
  annulled: null,
  may_remove: false,
  may_annul: true,
  version: 3,
};

const WITHOUT_RESULTS: ExamRequest = {
  ...WITH_RESULTS,
  id: '0193b4c2-0000-7000-8000-0000000d0002',
  date: '2026-12-20',
  exams: [{ id: '0193b4c2-0000-7000-8000-0000000e1001', name: 'Radiografia panorâmica' }],
  note: null,
  result_files: 0,
  files: [],
  may_remove: true,
  may_annul: false,
  version: 1,
};

const ANNULLED: ExamRequest = {
  ...WITH_RESULTS,
  id: '0193b4c2-0000-7000-8000-0000000d0003',
  date: '2026-11-10',
  files: [{ ...PANORAMICA, id: '0193b4c2-0000-7000-8000-0000000f0003', may_remove: false }],
  result_files: 1,
  annulled: { by: MARIA.id, by_name: 'Dra. Maria Teles', at: '2026-11-11T13:00:00Z', reason: 'Lançada na paciente errada' },
  may_annul: false,
};

const STORAGE = { used_bytes: 1288490189, limit_bytes: 5368709120, limit: '5 GB' };

function renderTab({ requests = [WITHOUT_RESULTS, WITH_RESULTS], keys = CLINICAL, user = MARIA, record = MARIANA_RECORD, handlers = {} }: { requests?: ExamRequest[]; keys?: string[]; user?: typeof MARIA; record?: Patient; handlers?: Handlers } = {}) {
  const fake = fakeApi({
    'GET /me': meResponse(user),
    'GET /me/permissions': () => Response.json({ data: keys }),
    'GET /professionals': () => Response.json({ data: [MARIA_PRO, RAFAEL] }),
    [`GET /patients/${ID}`]: () => Response.json({ data: record }),
    [`GET /patients/${ID}/clinical-notes`]: () => Response.json({ data: [] }),
    [`GET /patients/${ID}/anamnesis`]: () => Response.json({ data: { current: null, versions: [], link: null } }),
    [`GET /patients/${ID}/exam-requests`]: () => Response.json({ data: requests }),
    'GET /exam-groups': () => Response.json({ data: GROUPS }),
    'GET /exam-storage': () => Response.json({ data: STORAGE }),
    [`GET /exam-files/${PANORAMICA.id}/link`]: () => Response.json({ data: { url: `/api/v1/exam-files/${PANORAMICA.id}/content?expires=1&signature=abc`, expires_at: '2026-12-24T09:05:00-03:00' } }),
    [`GET /exam-files/${TOMOGRAFIA.id}/link`]: () => Response.json({ data: { url: `/api/v1/exam-files/${TOMOGRAFIA.id}/content?expires=1&signature=def`, expires_at: '2026-12-24T09:05:00-03:00' } }),
    ...handlers,
  });
  render(<App history={createMemoryHistory({ initialEntries: [`/pacientes/${ID}`] })} api={fake.api} />);

  return fake;
}

async function openTab() {
  await userEvent.click(await screen.findByRole('tab', { name: 'Exames' }));
}

const requestsTo = (requests: Request[], method: string, path: string) => requests.filter((request) => request.method === method && new URL(request.url).pathname === `/api/v1${path}`);

const fileOf = (name: string, bytes: number, type: string) => {
  const file = new File(['x'], name, { type });
  Object.defineProperty(file, 'size', { value: bytes });

  return file;
};

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
});

afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('RN-PRO-021: the Exames tab of the record', () => {
  it('RN-PRO-021: lists the requests with exams, note, results and the clinic storage', async () => {
    renderTab();
    await openTab();

    const list = await screen.findByRole('list', { name: 'Solicitações de exames' });
    const card = within(list).getByRole('listitem', { name: 'Solicitação de 01/12/2026' });
    expect(within(card).getByText('2 resultados')).toBeInTheDocument();
    expect(within(card).getByText('Solicitada por Dra. Maria Teles')).toBeInTheDocument();
    expect(within(within(card).getByRole('list', { name: 'Exames pedidos' })).getAllByRole('listitem').map((item) => item.textContent)).toEqual([
      'Radiografia panorâmica',
      'Tomografia de feixe cônico, região (36)',
    ]);
    expect(within(card).getByText('Observação: Avaliar periápice do 36 antes da endodontia.')).toBeInTheDocument();
    expect(within(card).getByText('panoramica.jpg')).toBeInTheDocument();
    expect(within(card).getByText(/DICOM · 38,7 MB · enviado em 03\/12\/2026 às 10:00 por Juliana Prado/)).toBeInTheDocument();
    expect(within(card).getByRole('button', { name: 'Abrir panoramica.jpg' })).toBeInTheDocument();
    expect(within(card).getByRole('button', { name: 'Baixar tomografia-36.dcm' })).toBeInTheDocument();
    expect(within(list).getByRole('listitem', { name: 'Solicitação de 20/12/2026' })).toHaveTextContent('Sem resultados');
    expect(await screen.findByText('1,2 GB de 5 GB')).toBeInTheDocument();
    expect(screen.getByRole('progressbar', { name: 'Armazenamento da clínica' })).toHaveAttribute('aria-valuenow', '24');
  });

  it('D-078: a JPEG or PNG shows the original itself as miniature, by the signed link', async () => {
    renderTab();
    await openTab();

    const card = await screen.findByRole('listitem', { name: 'Solicitação de 01/12/2026' });
    await vi.waitFor(() => expect(card.querySelectorAll('img')).toHaveLength(1));
    expect(card.querySelector('img')).toHaveAttribute('src', `/api/v1/exam-files/${PANORAMICA.id}/content?expires=1&signature=abc`);
  });

  it('RN-PRO-021: a removed patient has no exams', async () => {
    const fake = renderTab({ record: { ...MARIANA_RECORD, removed_at: '2026-12-19T13:00:00.000Z' } });
    await openTab();

    expect(screen.getByText('Paciente excluído: os exames não ficam disponíveis.')).toBeInTheDocument();
    expect(requestsTo(fake.requests, 'GET', `/patients/${ID}/exam-requests`)).toHaveLength(0);
  });

  it('RN-PRO-021: without clinical.write the tab only reads', async () => {
    renderTab({ keys: [...ALL_KEYS, 'clinical.view'] });
    await openTab();

    await screen.findByRole('list', { name: 'Solicitações de exames' });
    expect(screen.queryByRole('button', { name: /Nova solicitação/ })).not.toBeInTheDocument();
    expect(screen.queryByText('Enviar arquivos de resultado')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Remover/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Anular' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Abrir panoramica.jpg' })).toBeInTheDocument();
  });

  it('RN-PRO-021: a patient without requests says so', async () => {
    renderTab({ requests: [] });
    await openTab();

    expect(await screen.findByText('Nenhuma solicitação de exames ainda.')).toBeInTheDocument();
  });
});

describe('RN-PRO-021: new exam request', () => {
  it('D-074: the professional comes as requester, the date as today; only active exams show, and the request goes in the marked order', async () => {
    const fake = renderTab({
      requests: [],
      handlers: { [`POST /patients/${ID}/exam-requests`]: () => Response.json({ data: WITHOUT_RESULTS }, { status: 201 }) },
    });
    await openTab();
    await userEvent.click(await screen.findByRole('button', { name: /Nova solicitação/ }));

    expect(await screen.findByLabelText('Profissional solicitante')).toHaveValue(MARIA.id);
    expect(screen.getByLabelText('Data')).toHaveValue('2026-12-24');
    expect(screen.getByLabelText('Data')).toHaveAttribute('max', '2026-12-24');
    expect(await screen.findByRole('checkbox', { name: 'Radiografia panorâmica' })).toBeInTheDocument();
    expect(screen.queryByRole('checkbox', { name: 'Radiografia oclusal' })).not.toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'Cirúrgico' })).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('checkbox', { name: 'Tomografia de feixe cônico, região' }));
    await userEvent.click(screen.getByRole('checkbox', { name: 'Radiografia panorâmica' }));
    expect(screen.getByText('2 escolhidos')).toBeInTheDocument();
    await userEvent.selectOptions(screen.getByLabelText('Profissional solicitante'), RAFAEL.user_id);
    await userEvent.type(screen.getByLabelText(/Observação/), 'Região do 36.');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar solicitação' }));

    const sent = requestsTo(fake.requests, 'POST', `/patients/${ID}/exam-requests`);
    expect(sent).toHaveLength(1);
    expect(await bodyOf(sent[0])).toEqual({
      requester_id: RAFAEL.user_id,
      date: '2026-12-24',
      exam_ids: ['0193b4c2-0000-7000-8000-0000000e1003', '0193b4c2-0000-7000-8000-0000000e1001'],
      note: 'Região do 36.',
    });
    expect(screen.queryByRole('button', { name: 'Salvar solicitação' })).not.toBeInTheDocument();
  });

  it('D-074: a collaborator starts without a requester and sees the server message for each field', async () => {
    const fake = renderTab({
      user: JULIANA,
      requests: [],
      handlers: {
        [`POST /patients/${ID}/exam-requests`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', [
            { field: 'requester_id', code: 'EXAM_REQUESTER_REQUIRED', message: 'Escolha o profissional solicitante.' },
            { field: 'exam_ids', code: 'EXAM_REQUEST_EXAMS_REQUIRED', message: 'Escolha pelo menos 1 exame.' },
          ]),
      },
    });
    await openTab();
    await userEvent.click(await screen.findByRole('button', { name: /Nova solicitação/ }));

    expect(screen.getByLabelText('Profissional solicitante')).toHaveValue('');
    await userEvent.click(screen.getByRole('button', { name: 'Salvar solicitação' }));

    expect(await screen.findByText('Escolha o profissional solicitante.')).toBeInTheDocument();
    expect(screen.getByText('Escolha pelo menos 1 exame.')).toBeInTheDocument();
    expect(await bodyOf(requestsTo(fake.requests, 'POST', `/patients/${ID}/exam-requests`)[0])).toMatchObject({ requester_id: null, exam_ids: [], note: null });

    await userEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(screen.queryByRole('button', { name: 'Salvar solicitação' })).not.toBeInTheDocument();
  });

  it('RN-PRO-020: with no active exam in the catalog the form points to the catalog', async () => {
    renderTab({ requests: [], handlers: { 'GET /exam-groups': () => Response.json({ data: [GROUPS[2]] }) } });
    await openTab();
    await userEvent.click(await screen.findByRole('button', { name: /Nova solicitação/ }));

    expect(await screen.findByText(/Nenhum exame ativo no catálogo/)).toBeInTheDocument();
  });
});

describe('RN-PRO-023: remove or annul a request', () => {
  it('RN-PRO-023: a request without results is removed with its version', async () => {
    const fake = renderTab({ handlers: { [`DELETE /exam-requests/${WITHOUT_RESULTS.id}`]: () => new Response(null, { status: 204 }) } });
    await openTab();

    const card = await screen.findByRole('listitem', { name: 'Solicitação de 20/12/2026' });
    await userEvent.click(within(card).getByRole('button', { name: 'Excluir' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Excluir esta solicitação?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Excluir solicitação' }));

    const sent = requestsTo(fake.requests, 'DELETE', `/exam-requests/${WITHOUT_RESULTS.id}`);
    expect(sent).toHaveLength(1);
    expect(await bodyOf(sent[0])).toEqual({ version: 1 });
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
  });

  it('RN-PRO-023: a request with results is annulled with a reason; the server message shows in the field', async () => {
    let calls = 0;
    const fake = renderTab({
      handlers: {
        [`POST /exam-requests/${WITH_RESULTS.id}/annul`]: () => {
          calls++;

          return calls === 1
            ? problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'reason', code: 'CHANGE_REASON_REQUIRED', message: 'Informe o motivo.' }])
            : Response.json({ data: { ...WITH_RESULTS, annulled: ANNULLED.annulled } });
        },
      },
    });
    await openTab();

    const card = await screen.findByRole('listitem', { name: 'Solicitação de 01/12/2026' });
    expect(within(card).queryByRole('button', { name: 'Excluir' })).not.toBeInTheDocument();
    await userEvent.click(within(card).getByRole('button', { name: 'Anular' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Anular esta solicitação?' });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Anular solicitação' }));
    expect(await within(dialog).findByText('Informe o motivo.')).toBeInTheDocument();

    await userEvent.type(within(dialog).getByLabelText('Motivo'), 'Lançada na paciente errada');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Anular solicitação' }));

    const sent = requestsTo(fake.requests, 'POST', `/exam-requests/${WITH_RESULTS.id}/annul`);
    expect(await bodyOf(sent[1])).toEqual({ version: 3, reason: 'Lançada na paciente errada' });
  });

  it('D-082: an annulled request shows the reason, keeps its files and takes no new file', async () => {
    renderTab({ requests: [ANNULLED] });
    await openTab();

    const card = await screen.findByRole('listitem', { name: 'Solicitação de 10/11/2026' });
    expect(within(card).getByText('Anulada')).toBeInTheDocument();
    expect(within(card).getByText(/Motivo: Lançada na paciente errada/)).toBeInTheDocument();
    expect(within(card).getByText('panoramica.jpg')).toBeInTheDocument();
    expect(within(card).queryByText('Enviar arquivos de resultado')).not.toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: /^Remover/ })).not.toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: 'Anular' })).not.toBeInTheDocument();
  });
});

describe('RN-PRO-031: result files', () => {
  it('RN-PRO-031: sends each file on its own; one refused by the quota and one over 50 MB are listed, the others go', async () => {
    let call = 0;
    const fake = renderTab({
      handlers: {
        [`POST /exam-requests/${WITHOUT_RESULTS.id}/files`]: () => {
          call++;

          return call === 1
            ? Response.json({ data: { ...WITHOUT_RESULTS, files: [PANORAMICA], result_files: 1, version: 2 } }, { status: 201 })
            : problem(422, 'PLAN_LIMIT_REACHED', 'O armazenamento de exames da clínica chegou ao limite de 5 GB. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano.');
        },
      },
    });
    await openTab();

    const card = await screen.findByRole('listitem', { name: 'Solicitação de 20/12/2026' });
    const input = within(card).getByLabelText(/Enviar arquivos de resultado/);
    await userEvent.upload(input, [fileOf('panoramica.jpg', 4404019, 'image/jpeg'), fileOf('laudo.pdf', 2202010, 'application/pdf'), fileOf('arcada.dcm', 63963136, 'application/dicom')]);

    const alert = await within(card).findByRole('alert');
    expect(alert).toHaveTextContent('2 arquivos não foram enviados.');
    expect(alert).toHaveTextContent('laudo.pdf (2,1 MB): O armazenamento de exames da clínica chegou ao limite de 5 GB. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano.');
    expect(alert).toHaveTextContent('arcada.dcm (61 MB): passa do limite de 50 MB por arquivo.');
    expect(requestsTo(fake.requests, 'POST', `/exam-requests/${WITHOUT_RESULTS.id}/files`)).toHaveLength(2);
    expect(requestsTo(fake.requests, 'GET', '/exam-storage').length).toBeGreaterThan(1);
  });

  it('RN-PRO-031: a refused type shows the violation of the file', async () => {
    renderTab({
      handlers: {
        [`POST /exam-requests/${WITHOUT_RESULTS.id}/files`]: () =>
          problem(422, 'VALIDATION_FAILED', 'Há dados inválidos.', [{ field: 'file', code: 'EXAM_FILE_TYPE_NOT_ALLOWED', message: 'Envie JPEG, PNG, HEIC, PDF ou DICOM.' }]),
      },
    });
    await openTab();

    const card = await screen.findByRole('listitem', { name: 'Solicitação de 20/12/2026' });
    await userEvent.upload(within(card).getByLabelText(/Enviar arquivos de resultado/), fileOf('foto.jpg', 2048, 'image/jpeg'));

    expect(await within(card).findByRole('alert')).toHaveTextContent('1 arquivo não foi enviado.foto.jpg (2 KB): Envie JPEG, PNG, HEIC, PDF ou DICOM.');
  });

  it('RN-PRO-030: opening a file asks a fresh link and opens it', async () => {
    const target = { location: { href: '' }, close: vi.fn() };
    const open = vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    renderTab();
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: 'Baixar tomografia-36.dcm' }));

    await vi.waitFor(() => expect(target.location.href).toBe(`/api/v1/exam-files/${TOMOGRAFIA.id}/content?expires=1&signature=def`));
    expect(open).toHaveBeenCalledWith('about:blank', '_blank');
  });

  it('RN-PRO-030: when the link fails, the opened tab closes and the message shows', async () => {
    const target = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    renderTab({ handlers: { [`GET /exam-files/${TOMOGRAFIA.id}/link`]: () => problem(404, 'EXAM_FILE_NOT_FOUND', 'Arquivo não encontrado.') } });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: 'Baixar tomografia-36.dcm' }));

    expect(await screen.findByText('Arquivo não encontrado.')).toBeInTheDocument();
    expect(target.close).toHaveBeenCalled();
  });

  it('RN-PRO-022: a request prints as a PDF of the server, opened in a new tab', async () => {
    const target = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: vi.fn(() => 'blob:solicitacao') });
    const fake = renderTab({ handlers: { [`GET /exam-requests/${WITH_RESULTS.id}/pdf`]: () => new Response(new Blob(['%PDF-1.7'], { type: 'application/pdf' }), { headers: { 'Content-Type': 'application/pdf' } }) } });
    await openTab();

    const card = await screen.findByRole('listitem', { name: `Solicitação de ${WITH_RESULTS.date.split('-').reverse().join('/')}` });
    await userEvent.click(within(card).getByRole('button', { name: 'Imprimir (PDF)' }));

    await vi.waitFor(() => expect(target.location.href).toBe('blob:solicitacao'));
    expect(requestsTo(fake.requests, 'GET', `/exam-requests/${WITH_RESULTS.id}/pdf`)).toHaveLength(1);
  });

  it('RN-PRO-022: an annulled request does not print, and a refusal of the PDF closes the tab and shows why', async () => {
    const target = { location: { href: '' }, close: vi.fn() };
    vi.spyOn(window, 'open').mockReturnValue(target as unknown as Window);
    renderTab({
      requests: [WITH_RESULTS, ANNULLED],
      handlers: { [`GET /exam-requests/${WITH_RESULTS.id}/pdf`]: () => problem(422, 'PROFESSIONAL_LICENSE_REQUIRED', 'Cadastre o CRO/UF do profissional para emitir o documento.') },
    });
    await openTab();

    const annulled = await screen.findByRole('listitem', { name: `Solicitação de ${ANNULLED.date.split('-').reverse().join('/')}` });
    expect(within(annulled).queryByRole('button', { name: 'Imprimir (PDF)' })).not.toBeInTheDocument();
    const card = screen.getByRole('listitem', { name: `Solicitação de ${WITH_RESULTS.date.split('-').reverse().join('/')}` });
    await userEvent.click(within(card).getByRole('button', { name: 'Imprimir (PDF)' }));

    expect(await within(card).findByText('Cadastre o CRO/UF do profissional para emitir o documento.')).toBeInTheDocument();
    expect(target.close).toHaveBeenCalled();
  });

  it('RN-PRO-022: whoever only reads the record prints the request too', async () => {
    renderTab({ keys: [...ALL_KEYS, 'clinical.view'] });
    await openTab();

    const card = await screen.findByRole('listitem', { name: `Solicitação de ${WITH_RESULTS.date.split('-').reverse().join('/')}` });
    expect(within(card).getByRole('button', { name: 'Imprimir (PDF)' })).toBeInTheDocument();
    expect(within(card).queryByRole('button', { name: 'Anular' })).not.toBeInTheDocument();
  });

  it('RN-PRO-033: removing a file asks first and says the file stays for the legal period', async () => {
    const fake = renderTab({ handlers: { [`DELETE /exam-files/${PANORAMICA.id}`]: () => Response.json({ data: WITH_RESULTS }) } });
    await openTab();

    await userEvent.click(await screen.findByRole('button', { name: 'Remover panoramica.jpg' }));
    const dialog = screen.getByRole('alertdialog', { name: 'Remover panoramica.jpg?' });
    expect(dialog).toHaveTextContent('fica guardado pelo prazo legal');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Remover' }));

    expect(requestsTo(fake.requests, 'DELETE', `/exam-files/${PANORAMICA.id}`)).toHaveLength(1);
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
  });
});

describe('RN-PRO-034: storage', () => {
  it('RN-PRO-034: a full storage says the limit was reached', async () => {
    renderTab({ handlers: { 'GET /exam-storage': () => Response.json({ data: { ...STORAGE, used_bytes: STORAGE.limit_bytes } }) } });
    await openTab();

    expect(await screen.findByText('5 GB de 5 GB · limite atingido')).toBeInTheDocument();
  });

  it('RN-ASS-004: a plan without a limit shows only what is used, with no bar', async () => {
    renderTab({ handlers: { 'GET /exam-storage': () => Response.json({ data: { used_bytes: 1288490189, limit_bytes: null, limit: null } }) } });
    await openTab();

    expect(await screen.findByText('1,2 GB, sem limite')).toBeInTheDocument();
    expect(screen.queryByRole('progressbar', { name: 'Armazenamento da clínica' })).not.toBeInTheDocument();
  });

  it('RN-PRO-034: sizes read in KB, MB and GB, base 1024', () => {
    expect(formatBytes(1)).toBe('1 byte');
    expect(formatBytes(900)).toBe('900 bytes');
    expect(formatBytes(2048)).toBe('2 KB');
    expect(formatBytes(4404019)).toBe('4,2 MB');
    expect(formatBytes(150 * 1024 * 1024)).toBe('150 MB');
    expect(formatBytes(5368709120)).toBe('5 GB');
  });
});

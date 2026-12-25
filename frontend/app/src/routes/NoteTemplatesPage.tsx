import type { NoteTemplateCategory } from '@odontoapp/api-client';
import { Button, Card, ErrorBox, Field, Modal, Notice } from '@odontoapp/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from '../api';
import { CATALOG_MANAGE, NOTE_TEMPLATES_KEY, useNoteTemplates } from '../clinical';
import { fieldErrors } from '../forms';
import { useMyPermissions } from '../patients';
import { ExamCatalogPanel } from './ExamCatalogPanel';
import { PrescriptionTemplatesPanel } from './PrescriptionTemplatesPanel';
import { errorText } from './PatientsPage';

const small = 'h-8 px-2.5 text-[13px] wide:h-8';

/** The message of the first broken field, or of the whole answer. */
function firstError(error: unknown): string {
  const errors = Object.values(fieldErrors(error));

  return errors[0] ?? errorText(error);
}

/** One phrase: read, or edited in place. */
function PhraseRow({ phrase, canManage, busy, onSave, onRemove }: { phrase: string; canManage: boolean; busy: boolean; onSave: (text: string) => void; onRemove: () => void }) {
  const [editing, setEditing] = useState(false);
  const [text, setText] = useState(phrase);

  if (editing) {
    return (
      <li className="flex flex-wrap items-end gap-2 border-b border-[#EEF2F5] px-5 py-3 last:border-b-0">
        <Field label="Frase" value={text} onChange={(event) => setText(event.target.value)} className="flex-[1_1_320px]" />
        <Button
          className={small}
          busy={busy}
          onClick={() => {
            onSave(text);
            setEditing(false);
          }}
        >
          Salvar
        </Button>
        <Button
          variant="secondary"
          className={small}
          onClick={() => {
            setText(phrase);
            setEditing(false);
          }}
        >
          Cancelar
        </Button>
      </li>
    );
  }

  return (
    <li className="flex flex-wrap items-center gap-x-4 gap-y-2.5 border-b border-[#EEF2F5] px-5 py-3.5 last:border-b-0 hover:bg-[#F7FBFC]">
      <span className="flex-[1_1_260px] text-sm leading-normal">{phrase}</span>
      {canManage ? (
        <span className="flex gap-1.5">
          <Button variant="secondary" className={small} onClick={() => setEditing(true)}>
            Editar
          </Button>
          <Button variant="secondary" className={`${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`} aria-label={`Remover a frase: ${phrase}`} disabled={busy} onClick={onRemove}>
            Remover
          </Button>
        </span>
      ) : null}
    </li>
  );
}

/** The phrases of the chosen category, and what catalog.manage may change in it. */
function CategoryPanel({ category, canManage, onRemove }: { category: NoteTemplateCategory; canManage: boolean; onRemove: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [phrase, setPhrase] = useState('');
  const [renaming, setRenaming] = useState(false);
  const [name, setName] = useState(category.name);
  const save = useMutation({
    mutationFn: async (next: { name: string; phrases: string[] }) => {
      await api.PUT('/note-templates/{category}', { params: { path: { category: category.id } }, body: { version: category.version, ...next } });
    },
    onSuccess: async () => {
      setPhrase('');
      setRenaming(false);
      await queryClient.invalidateQueries({ queryKey: NOTE_TEMPLATES_KEY });
    },
  });
  const count = category.phrases.length;

  return (
    <section aria-labelledby="h-frases" className="flex min-w-0 flex-[3_1_520px] flex-col overflow-hidden rounded-[16px] border border-[#E3EAEE] bg-surface shadow-soft">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#EEF2F5] px-5 py-4">
        {renaming ? (
          <form
            className="flex flex-[1_1_320px] flex-wrap items-end gap-2"
            onSubmit={(event) => {
              event.preventDefault();
              save.mutate({ name, phrases: category.phrases });
            }}
          >
            <Field label="Nome da categoria" value={name} onChange={(event) => setName(event.target.value)} className="flex-[1_1_240px]" />
            <Button type="submit" className={small} busy={save.isPending}>
              Salvar
            </Button>
            <Button
              variant="secondary"
              className={small}
              onClick={() => {
                setName(category.name);
                setRenaming(false);
              }}
            >
              Cancelar
            </Button>
          </form>
        ) : (
          <div className="flex flex-col gap-0.5">
            <h2 id="h-frases" className="m-0 text-[17px] font-semibold">
              {category.name}
            </h2>
            <span className="text-[13px] text-text-muted">{count === 1 ? '1 frase' : `${count} frases`} · clique em uma na ficha para usar</span>
          </div>
        )}
        {canManage && !renaming ? (
          <span className="flex gap-1.5">
            <Button variant="secondary" className={small} onClick={() => setRenaming(true)}>
              Renomear
            </Button>
            <Button variant="secondary" className={`${small} border-[#E9B9B4] text-danger hover:bg-danger-soft`} onClick={onRemove}>
              Excluir categoria
            </Button>
          </span>
        ) : null}
      </div>
      {save.isError ? (
        <div className="px-5 pt-4">
          <ErrorBox title={firstError(save.error)} />
        </div>
      ) : null}
      {count === 0 ? (
        <p className="m-0 px-5 py-7 text-center text-sm text-text-muted">Nenhuma frase nesta categoria ainda.</p>
      ) : (
        <ul aria-label={`Frases de ${category.name}`} className="m-0 list-none p-0">
          {category.phrases.map((text, index) => (
            <PhraseRow
              key={`${category.version}-${index}`}
              phrase={text}
              canManage={canManage}
              busy={save.isPending}
              onSave={(changed) => save.mutate({ name: category.name, phrases: category.phrases.map((old, at) => (at === index ? changed : old)) })}
              onRemove={() => save.mutate({ name: category.name, phrases: category.phrases.filter((_, at) => at !== index) })}
            />
          ))}
        </ul>
      )}
      {canManage ? (
        <form
          className="flex flex-wrap items-end gap-2.5 border-t border-[#EEF2F5] bg-[#F7FAFB] px-5 py-4"
          onSubmit={(event) => {
            event.preventDefault();
            save.mutate({ name: category.name, phrases: [...category.phrases, phrase] });
          }}
        >
          <Field label="Nova frase" value={phrase} onChange={(event) => setPhrase(event.target.value)} className="flex-[1_1_320px]" />
          <Button type="submit" busy={save.isPending}>
            + Adicionar frase
          </Button>
        </form>
      ) : null}
      <div className="mx-5 my-4 rounded-xl bg-background px-3.5 py-3 text-[13px] leading-normal text-neutral-strong">
        Na ficha, cada frase escolhida entra como uma linha no fim do texto da evolução, que continua editável. Mudar um modelo não altera evoluções já registradas.
      </div>
    </section>
  );
}

function NewCategoryForm({ onCreated, onCancel }: { onCreated: (id: string) => void; onCancel: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const [name, setName] = useState('');
  const create = useMutation({
    mutationFn: async () => {
      const { data } = await api.POST('/note-templates', { body: { name, phrases: [] } });

      return data?.data.id ?? null;
    },
    onSuccess: async (id) => {
      await queryClient.invalidateQueries({ queryKey: NOTE_TEMPLATES_KEY });
      if (id !== null) onCreated(id);
    },
  });

  return (
    <form
      aria-label="Nova categoria"
      className="flex flex-col gap-2 px-2.5 py-2"
      onSubmit={(event) => {
        event.preventDefault();
        create.mutate();
      }}
    >
      <Field label="Nome da categoria" value={name} onChange={(event) => setName(event.target.value)} error={create.isError ? firstError(create.error) : undefined} />
      <span className="flex gap-1.5">
        <Button type="submit" className={small} busy={create.isPending}>
          Criar
        </Button>
        <Button variant="secondary" className={small} onClick={onCancel}>
          Cancelar
        </Button>
      </span>
    </form>
  );
}

function RemoveCategoryDialog({ category, onClose }: { category: NoteTemplateCategory; onClose: () => void }) {
  const api = useApi();
  const queryClient = useQueryClient();
  const remove = useMutation({
    mutationFn: async () => {
      await api.DELETE('/note-templates/{category}', { params: { path: { category: category.id } }, body: { version: category.version } });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: NOTE_TEMPLATES_KEY });
      onClose();
    },
  });

  return (
    <Modal
      alert
      title={`Excluir a categoria ${category.name}?`}
      onClose={onClose}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            Voltar
          </Button>
          <Button variant="danger" busy={remove.isPending} onClick={() => remove.mutate()}>
            Excluir categoria
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <p className="m-0 text-sm leading-normal">
          {category.phrases.length === 0 ? 'A categoria não tem frases.' : `As ${category.phrases.length} frases dela também saem.`} As evoluções já registradas não mudam.
        </p>
        {remove.isError ? <ErrorBox title={errorText(remove.error)} /> : null}
      </div>
    </Modal>
  );
}

/**
 * Modelos do prontuário (prototype ModelosProntuario): the tab Evolução, with
 * the categories of evolution templates and their phrases (RN-PRO-003), and
 * the tab Exames, with the exam catalog (RN-PRO-020), and the tab Receita,
 * with the prescription templates (RN-PRO-040). Everyone reads them; changing
 * asks catalog.manage.
 */
export function NoteTemplatesPage() {
  const templates = useNoteTemplates();
  const permissions = useMyPermissions();
  const canManage = (permissions.data ?? []).includes(CATALOG_MANAGE);
  const [chosen, setChosen] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const [removing, setRemoving] = useState<NoteTemplateCategory | null>(null);
  const [tab, setTab] = useState<'evo' | 'exa' | 'rec'>('evo');
  const categories = templates.data ?? [];
  const current = categories.find((category) => category.id === chosen) ?? categories[0];

  return (
    <>
      <div className="flex flex-col gap-1">
        <h1 className="m-0 text-[30px] font-bold leading-tight tracking-[-0.02em]">Modelos do prontuário</h1>
        <span className="text-sm text-text-muted">Textos prontos usados na ficha do paciente. Editáveis por quem tem a permissão de catálogos.</span>
      </div>

      <div role="tablist" aria-label="Tipos de modelo" className="flex gap-1 self-start rounded-xl bg-[#EEF2F5] p-1">
        {(
          [
            ['evo', 'Evolução'],
            ['exa', 'Exames'],
            ['rec', 'Receita'],
          ] as const
        ).map(([key, label]) => (
          <button
            key={key}
            type="button"
            role="tab"
            aria-selected={tab === key}
            onClick={() => setTab(key)}
            className={`h-9 rounded-lg border-0 px-4 text-[13.5px] ${tab === key ? 'bg-surface font-semibold text-primary-strong shadow-[0_1px_3px_rgba(16,40,48,.12)]' : 'bg-transparent font-medium text-neutral-strong'}`}
          >
            {label}
          </button>
        ))}
      </div>

      {tab === 'exa' ? (
        <ExamCatalogPanel canManage={canManage} />
      ) : tab === 'rec' ? (
        <PrescriptionTemplatesPanel canManage={canManage} />
      ) : templates.isPending ? (
        <p role="status" className="m-0 text-text-muted">
          Carregando…
        </p>
      ) : templates.isError ? (
        <ErrorBox title={errorText(templates.error)} />
      ) : (
        <div className="flex flex-wrap items-start gap-6">
          <Card className="flex flex-[1_1_250px] flex-col gap-0.5 p-2.5">
            <nav aria-label="Categorias" className="flex flex-col gap-0.5">
              <span className="px-2.5 pb-1.5 pt-2 text-[11.5px] font-semibold uppercase tracking-[0.06em] text-text-muted">Categorias</span>
              {categories.map((category) => {
                const selected = category.id === current?.id;

                return (
                  <button
                    key={category.id}
                    type="button"
                    aria-current={selected ? 'true' : undefined}
                    onClick={() => setChosen(category.id)}
                    className={`flex min-h-[42px] items-center justify-between gap-2 rounded-[10px] border-0 px-2.5 text-left text-sm ${selected ? 'bg-primary-soft font-semibold text-primary-strong' : 'bg-transparent text-text hover:bg-background'}`}
                  >
                    {category.name}
                    <span className={`inline-flex h-[22px] min-w-6 items-center justify-center rounded-full px-1.5 text-xs font-semibold ${selected ? 'bg-surface text-primary-strong' : 'bg-neutral-soft text-text-muted'}`}>{category.phrases.length}</span>
                  </button>
                );
              })}
            </nav>
            {canManage ? (
              creating ? (
                <NewCategoryForm
                  onCreated={(id) => {
                    setChosen(id);
                    setCreating(false);
                  }}
                  onCancel={() => setCreating(false)}
                />
              ) : (
                <button type="button" onClick={() => setCreating(true)} className="flex min-h-[42px] items-center rounded-[10px] border-0 bg-transparent px-2.5 text-left text-sm font-semibold text-primary hover:bg-background">
                  + Nova categoria
                </button>
              )
            ) : null}
          </Card>
          {current ? (
            <CategoryPanel key={current.id} category={current} canManage={canManage} onRemove={() => setRemoving(current)} />
          ) : (
            <div className="flex-[3_1_520px]">
              <Notice tone="neutral">{canManage ? 'Nenhuma categoria ainda. Crie a primeira em "Nova categoria".' : 'Nenhuma categoria ainda.'}</Notice>
            </div>
          )}
        </div>
      )}

      {removing ? (
        <RemoveCategoryDialog
          category={removing}
          onClose={() => {
            setRemoving(null);
            setChosen(null);
          }}
        />
      ) : null}
    </>
  );
}

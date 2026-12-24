import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { Button } from './Button';
import { Modal } from './Modal';

function Harness({ onConfirm = () => undefined }: { onConfirm?: () => void }) {
  const [open, setOpen] = useState(false);

  return (
    <>
      <Button onClick={() => setOpen(true)}>Remover usuário</Button>
      {open ? (
        <Modal
          alert
          title="Remover Juliana Prado?"
          onClose={() => setOpen(false)}
          actions={
            <>
              <Button variant="secondary" onClick={() => setOpen(false)}>
                Cancelar
              </Button>
              <Button variant="danger" onClick={onConfirm}>
                Confirmar
              </Button>
            </>
          }
        >
          O acesso acaba agora.
        </Modal>
      ) : null}
    </>
  );
}

describe('D-050: Modal', () => {
  it('D-050: opens labelled by its title, modal, with focus on the first action', async () => {
    render(<Harness />);
    await userEvent.click(screen.getByRole('button', { name: 'Remover usuário' }));

    const dialog = screen.getByRole('alertdialog', { name: 'Remover Juliana Prado?' });
    expect(dialog).toHaveAttribute('aria-modal', 'true');
    expect(screen.getByRole('button', { name: 'Cancelar' })).toHaveFocus();
  });

  it('D-050: Tab and Shift+Tab keep the focus inside', async () => {
    render(<Harness />);
    await userEvent.click(screen.getByRole('button', { name: 'Remover usuário' }));

    await userEvent.tab();
    expect(screen.getByRole('button', { name: 'Confirmar' })).toHaveFocus();
    await userEvent.tab();
    expect(screen.getByRole('button', { name: 'Cancelar' })).toHaveFocus();
    await userEvent.tab({ shift: true });
    expect(screen.getByRole('button', { name: 'Confirmar' })).toHaveFocus();
  });

  it('D-050: Esc closes and the focus returns to the button that opened it', async () => {
    render(<Harness />);
    const opener = screen.getByRole('button', { name: 'Remover usuário' });
    await userEvent.click(opener);

    await userEvent.keyboard('{Escape}');

    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    expect(opener).toHaveFocus();
  });

  it('D-050: the actions work from inside the window', async () => {
    const onConfirm = vi.fn();
    render(<Harness onConfirm={onConfirm} />);
    await userEvent.click(screen.getByRole('button', { name: 'Remover usuário' }));

    await userEvent.click(screen.getByRole('button', { name: 'Confirmar' }));

    expect(onConfirm).toHaveBeenCalledOnce();
  });

  it('D-050: a plain dialog without focusable content focuses the panel itself', () => {
    render(
      <Modal title="Aviso" onClose={() => undefined}>
        Só texto.
      </Modal>,
    );

    expect(screen.getByRole('dialog', { name: 'Aviso' })).toHaveFocus();
  });

  it('D-050: the wide window has a subtitle under the title', () => {
    render(
      <Modal wide title="Novo registro na agenda" subtitle="Dra. Maria Teles · quinta-feira, 10/12/2026" onClose={() => undefined}>
        Formulário.
      </Modal>,
    );

    const dialog = screen.getByRole('dialog', { name: 'Novo registro na agenda' });
    expect(dialog).toHaveClass('max-w-[980px]');
    expect(dialog).toHaveTextContent('Dra. Maria Teles · quinta-feira, 10/12/2026');
  });
});

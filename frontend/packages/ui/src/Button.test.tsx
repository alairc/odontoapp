import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { Button } from './Button';

describe('D-026: Button', () => {
  it('D-026: is a plain button (type="button") with the primary style by default', async () => {
    const onClick = vi.fn();
    render(<Button onClick={onClick}>Salvar</Button>);

    const button = screen.getByRole('button', { name: 'Salvar' });
    await userEvent.click(button);

    expect(button).toHaveAttribute('type', 'button');
    expect(button.className).toContain('bg-primary');
    expect(onClick).toHaveBeenCalledOnce();
  });

  it('D-026: secondary and danger variants, submit type and extra classes', () => {
    render(
      <>
        <Button variant="secondary">Cancelar</Button>
        <Button variant="danger" type="submit" className="w-full">
          Excluir
        </Button>
      </>,
    );

    expect(screen.getByRole('button', { name: 'Cancelar' }).className).toContain('border-border-input');
    const danger = screen.getByRole('button', { name: 'Excluir' });
    expect(danger).toHaveAttribute('type', 'submit');
    expect(danger.className).toContain('bg-danger');
    expect(danger.className).toMatch(/ w-full$/);
  });

  it('D-050: 44 px tall on the phone and 40 px from 800 px up', () => {
    render(<Button>Entrar</Button>);

    expect(screen.getByRole('button', { name: 'Entrar' }).className).toMatch(/\bh-11\b.*\bwide:h-10\b/);
  });

  it('D-050: a busy button is blocked and says so to assistive technology', async () => {
    const onClick = vi.fn();
    render(
      <Button busy onClick={onClick}>
        Entrando…
      </Button>,
    );

    const button = screen.getByRole('button', { name: 'Entrando…' });
    await userEvent.click(button);

    expect(button).toBeDisabled();
    expect(button).toHaveAttribute('aria-busy', 'true');
    expect(onClick).not.toHaveBeenCalled();
  });

  it('D-026: a disabled button does not fire', async () => {
    const onClick = vi.fn();
    render(
      <Button disabled onClick={onClick}>
        Enviar
      </Button>,
    );

    await userEvent.click(screen.getByRole('button', { name: 'Enviar' }));

    expect(onClick).not.toHaveBeenCalled();
  });
});

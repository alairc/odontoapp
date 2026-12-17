import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { Field } from './Field';

describe('D-050: Field', () => {
  it('D-050: the label names the input and typing reaches it', async () => {
    render(<Field label="E-mail" type="email" name="email" />);

    const input = screen.getByLabelText('E-mail');
    await userEvent.type(input, 'maria.teles@exemplo.com');

    expect(input).toHaveValue('maria.teles@exemplo.com');
    expect(input).not.toHaveAttribute('aria-invalid');
    expect(input).not.toHaveAttribute('aria-describedby');
  });

  it('D-050: help is read with the field', () => {
    render(<Field label="Senha" hint="Mínimo de 10 caracteres." />);

    expect(screen.getByLabelText('Senha')).toHaveAccessibleDescription('Mínimo de 10 caracteres.');
  });

  it('ADR-0002: the error marks the field invalid and is read before the help', () => {
    render(<Field label="Senha" hint="Mínimo de 10 caracteres." error="A senha é muito curta." />);

    const input = screen.getByLabelText('Senha');

    expect(input).toHaveAttribute('aria-invalid', 'true');
    expect(input).toHaveAccessibleDescription('A senha é muito curta. Mínimo de 10 caracteres.');
    expect(input.parentElement?.className).toContain('border-danger');
  });

  it('D-050: two fields with the same label get different ids', () => {
    render(
      <>
        <Field label="Nome" />
        <Field label="Nome" />
      </>,
    );

    const [first, second] = screen.getAllByLabelText('Nome');
    expect(first?.id).not.toBe(second?.id);
  });

  it('D-050: a link beside the label and a button inside the border keep the field named by its label', async () => {
    render(
      <Field
        label="Senha"
        type="password"
        labelAside={<a href="/recuperar-senha">Esqueci minha senha</a>}
        trailing={<button type="button">Mostrar</button>}
      />,
    );

    const input = screen.getByLabelText('Senha');
    expect(screen.getByRole('link', { name: 'Esqueci minha senha' })).toBeInTheDocument();
    expect(input.parentElement).toContainElement(screen.getByRole('button', { name: 'Mostrar' }));
    await userEvent.type(input, 'abc');
    expect(input).toHaveValue('abc');
  });
});

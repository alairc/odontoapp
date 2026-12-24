import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Card, ErrorBox, Notice, Tag } from './Surfaces';

describe('D-050: card, tag, notice and error box', () => {
  it('D-050: the card has 16 px corners and the soft shadow', () => {
    render(<Card aria-label="Dados">conteúdo</Card>);

    const card = screen.getByRole('region', { name: 'Dados' });
    expect(card.className).toContain('rounded-card');
    expect(card.className).toContain('shadow-soft');
  });

  it('D-050: the tag is rounded and its text names the state', () => {
    render(<Tag tone="success">Ativo</Tag>);

    const tag = screen.getByText('Ativo');
    expect(tag.className).toContain('rounded-tag');
    expect(tag.className).toContain('bg-success-soft');
  });

  it('D-050: a notice is a note, or a status when it reports the result of an action', () => {
    render(
      <>
        <Notice>Este é o titular da conta.</Notice>
        <Notice tone="success" live>
          Alterações salvas.
        </Notice>
      </>,
    );

    expect(screen.getByRole('note')).toHaveTextContent('Este é o titular da conta.');
    expect(screen.getByRole('status')).toHaveTextContent('Alterações salvas.');
  });

  it('ADR-0002: the error box is an alert with every message at once', () => {
    render(<ErrorBox title="Confira os campos." messages={['Informe o e-mail.', 'Informe a senha.']} />);

    const alert = screen.getByRole('alert');
    expect(alert).toHaveTextContent('Confira os campos.');
    expect(screen.getAllByRole('listitem').map((item) => item.textContent)).toEqual(['Informe o e-mail.', 'Informe a senha.']);
  });

  it('ADR-0002: an error box with only a title has no list', () => {
    render(<ErrorBox title="E-mail ou senha incorretos." />);

    expect(screen.getByRole('alert')).toHaveTextContent('E-mail ou senha incorretos.');
    expect(screen.queryByRole('list')).not.toBeInTheDocument();
  });
});

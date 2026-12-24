import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Button } from './Button';
import { SaveBar } from './SaveBar';

describe('D-050: SaveBar', () => {
  it('D-050: a named region, fixed at the bottom, with the state read as status', () => {
    render(
      <SaveBar state="dirty" message="2 alterações não salvas">
        <Button>Salvar alterações</Button>
      </SaveBar>,
    );

    const region = screen.getByRole('region', { name: 'Salvar alterações' });
    expect(region.className).toContain('sticky');
    expect(screen.getByRole('status')).toHaveTextContent('2 alterações não salvas');
    expect(screen.getByRole('status').className).toContain('text-warning-strong');
    expect(screen.getByRole('button', { name: 'Salvar alterações' })).toBeInTheDocument();
  });

  it('D-050: saved and read-only states use their own color', () => {
    const { rerender } = render(<SaveBar state="saved" message="Alterações salvas." />);
    expect(screen.getByRole('status').className).toContain('text-success-strong');

    rerender(<SaveBar state="readonly" message="Só consulta." />);
    expect(screen.getByRole('status').className).toContain('text-text-muted');
  });
});

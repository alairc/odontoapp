import { ApiError } from '@odontoapp/api-client';
import { describe, expect, it } from 'vitest';
import { fieldErrors, waitText } from './forms';

describe('ADR-0002: form errors', () => {
  it('ADR-0002: joins the messages of one field and keeps every field', () => {
    const error = new ApiError({
      type: 'about:blank',
      title: 'Dados inválidos',
      status: 422,
      detail: null,
      code: 'VALIDATION_FAILED',
      correlation_id: null,
      violations: [
        { field: 'password', code: 'A', message: 'Primeira.' },
        { field: 'email', code: 'B', message: 'Outra.' },
        { field: 'password', code: 'C', message: 'Segunda.' },
      ],
    });

    expect(fieldErrors(error)).toEqual({ password: 'Primeira. Segunda.', email: 'Outra.' });
    expect(fieldErrors(new Error('rede'))).toEqual({});
  });

  it('RN-IAM-017: tells the wait in seconds or whole minutes', () => {
    expect(waitText(null)).toBe('Aguarde um pouco');
    expect(waitText(0)).toBe('Aguarde um pouco');
    expect(waitText(1)).toBe('Aguarde 1 segundo');
    expect(waitText(42)).toBe('Aguarde 42 segundos');
    expect(waitText(60)).toBe('Aguarde 1 minuto');
    expect(waitText(61)).toBe('Aguarde 2 minutos');
  });
});

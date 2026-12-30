import { describe, expect, it } from 'vitest';
import { leadingZeroBits, solveProofOfWork } from './captcha';

async function sha256Hex(text: string): Promise<Uint8Array> {
  return new Uint8Array(await globalThis.crypto.subtle.digest('SHA-256', new TextEncoder().encode(text)));
}

describe('RN-IAM-017: proof-of-work captcha (D-032)', () => {
  it('RN-IAM-017: counts the zero bits at the start, as the server does', () => {
    expect(leadingZeroBits(new Uint8Array([0x80]))).toBe(0);
    expect(leadingZeroBits(new Uint8Array([0x0f, 0xff]))).toBe(4);
    expect(leadingZeroBits(new Uint8Array([0x00, 0x01]))).toBe(15);
    expect(leadingZeroBits(new Uint8Array([0x00, 0x00]))).toBe(16);
  });

  it('RN-IAM-017: finds a decimal counter whose SHA-256 of "challenge:counter" has the difficulty in zero bits', async () => {
    const solution = await solveProofOfWork('desafio-ficticio.1797000000.abc', 10);

    expect(solution).toMatch(/^[0-9]{1,20}$/);
    expect(leadingZeroBits(await sha256Hex(`desafio-ficticio.1797000000.abc:${solution}`))).toBeGreaterThanOrEqual(10);
  });

  it('RN-IAM-017: the answer is the first counter that solves it', async () => {
    const solution = Number(await solveProofOfWork('outro-desafio', 6));

    for (let counter = 0; counter < solution; counter++) {
      expect(leadingZeroBits(await sha256Hex(`outro-desafio:${counter}`))).toBeLessThan(6);
    }
  });
});

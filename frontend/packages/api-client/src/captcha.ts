/**
 * Proof of work of the captcha, in the login and in the sign-up of the site (D-032, RN-IAM-017, RN-ASS-023): find a decimal
 * counter whose SHA-256 of "challenge:counter" starts with `difficulty` zero
 * bits. The server checks it the same way (ProofOfWork.php); no third party.
 */

type Sha256 = (data: Uint8Array<ArrayBuffer>) => Promise<ArrayBuffer>;

const BATCH = 256;

const webCryptoSha256: Sha256 = (data) => globalThis.crypto.subtle.digest('SHA-256', data);

/** Zero bits at the start of a digest. */
export function leadingZeroBits(bytes: Uint8Array): number {
  let bits = 0;

  for (const byte of bytes) {
    if (byte !== 0) {
      return bits + Math.clz32(byte) - 24;
    }

    bits += 8;
  }

  return bits;
}

/** The first counter that solves the challenge, as the decimal text the API expects. */
export async function solveProofOfWork(challenge: string, difficulty: number, sha256: Sha256 = webCryptoSha256): Promise<string> {
  const encoder = new TextEncoder();

  for (let start = 0; start < Number.MAX_SAFE_INTEGER; start += BATCH) {
    const counters = Array.from({ length: BATCH }, (_, index) => start + index);
    const digests = await Promise.all(counters.map((counter) => sha256(encoder.encode(`${challenge}:${counter}`))));
    const found = digests.findIndex((digest) => leadingZeroBits(new Uint8Array(digest)) >= difficulty);

    if (found !== -1) {
      return String(counters[found]);
    }
  }

  throw new Error('Desafio de segurança sem solução.');
}

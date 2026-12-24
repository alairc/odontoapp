/** Mark of OdontoApp: the tooth on a white tile, beside the name, on dark backgrounds. */
const TOOTH = 'M7 3c-2.2 0-4 1.8-4 4.4 0 2.4.9 3.6 1.6 5.6.8 2.4.9 8 2.9 8 1.7 0 1.6-4.5 3-6.5.4-.6 1-.6 1.4 0 1.4 2 1.3 6.5 3 6.5 2 0 2.1-5.6 2.9-8 .7-2 1.6-3.2 1.6-5.6C21 4.8 19.2 3 17 3c-2 0-3 1.2-5 1.2S9 3 7 3z';

export function Icon({ path, size = 18 }: { path: string; size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={path} />
    </svg>
  );
}

export function Brand({ size }: { size: 'sm' | 'md' | 'lg' }) {
  const box = { sm: 'size-8 rounded-[9px]', md: 'size-[34px] rounded-[10px]', lg: 'size-10 rounded-[11px]' }[size];

  return (
    <span className="flex items-center gap-2">
      <span className={`flex shrink-0 items-center justify-center bg-surface text-primary ${box}`}>
        <Icon path={TOOTH} size={size === 'sm' ? 18 : size === 'md' ? 20 : 22} />
      </span>
      <span className={`font-bold text-surface ${{ sm: 'text-lg', md: 'text-[19px]', lg: 'text-[22px]' }[size]}`}>OdontoApp</span>
    </span>
  );
}

/**
 * Visual tokens of direction A, "Clínico sóbrio" (D-026), with the modern
 * style of D-050 (docs/design/identidade-visual.md). styles.css repeats them
 * in the Tailwind @theme; tokens.test.ts keeps both in step and checks WCAG AA
 * contrast.
 */
export const colors = {
  primary: '#0B6E7F',
  'primary-strong': '#08525F',
  'primary-soft': '#E6F2F4',
  danger: '#B42318',
  text: '#12202B',
  'text-muted': '#4A5B68',
  border: '#D9E1E6',
  'border-input': '#B9C6CF',
  surface: '#FFFFFF',
  background: '#F5F8FA',
  /** D-050: dark end and middle of the gradient (sidebar, public screens). */
  deep: '#053038',
  'deep-mid': '#0A5866',
  /** D-050: highlight only on dark backgrounds (icon, focus, check); never text on light. */
  accent: '#7FD9CB',
  /** D-050: small text on the gradient and inactive sidebar items. */
  'on-dark': '#D5ECF0',
  /** D-050: table header background. */
  'table-head': '#F7FAFB',
  /** Soft tones of tags, notices and error boxes (prototypes of delivery 6). */
  'neutral-soft': '#EEF2F6',
  'neutral-strong': '#3B4A5A',
  'success-soft': '#E4F4EA',
  'success-strong': '#1D6B3A',
  'warning-soft': '#FFF6E5',
  'warning-strong': '#7A3E00',
  'danger-soft': '#FDECEA',
  'danger-strong': '#8A1C12',
} as const;

/**
 * Agenda colors (RN-IAM-016): the six options of the legacy, by the name the
 * API sends. The hex values reuse colors of the visual identity.
 */
export const agendaColors = {
  dark_green: { label: 'Verde escuro', hex: '#1D6B3A' },
  gray: { label: 'Cinza', hex: '#7D8FA0' },
  green: { label: 'Verde', hex: '#2E9455' },
  blue: { label: 'Azul', hex: '#2F6FB5' },
  yellow: { label: 'Amarelo', hex: '#D9A441' },
  red: { label: 'Vermelho', hex: '#B42318' },
} as const;

export type AgendaColor = keyof typeof agendaColors;

/**
 * How an avatar shows an agenda color: filled, with white initials, only when
 * white text reaches WCAG AA on it; otherwise a ring around the light avatar.
 */
export function agendaAvatar(color: AgendaColor): { kind: 'fill' | 'ring'; hex: string } {
  const { hex } = agendaColors[color];

  return { kind: contrast('#FFFFFF', hex) >= 4.5 ? 'fill' : 'ring', hex };
}

/** D-050: gradients and shadows. */
export const effects = {
  'gradient-dark': 'linear-gradient(160deg, #053038 0%, #0A5866 55%, #0B6E7F 100%)',
  'gradient-dark-alt': 'linear-gradient(135deg, #053038, #0B6E7F)',
  'shadow-soft': '0 1px 2px rgba(16,40,48,.04), 0 4px 16px rgba(16,40,48,.06)',
  'shadow-float': '0 30px 80px rgba(2,24,29,.45)',
} as const;

/** Appointment status (RN-AGE-030): background, text and mark. The label always names the status. */
export const statusColors = {
  scheduled: { bg: '#EEF2F6', text: '#3B4A5A', mark: '#7D8FA0' },
  confirmed: { bg: '#E3F0FB', text: '#0F4C81', mark: '#2F7CC0' },
  attended: { bg: '#E4F4EA', text: '#1D6B3A', mark: '#2E9455' },
  'no-show': { bg: '#FDEFE3', text: '#8F420A', mark: '#D9731F' },
  canceled: { bg: '#F1F1F1', text: '#666666', mark: '#A3A3A3' },
  commitment: { bg: '#F0EEF8', text: '#4A3F7A', mark: '#8A7CC8' },
  block: { bg: '#F3F5F7', text: '#4A5B68', mark: '#9AA8B3' },
} as const;

export type ColorToken = keyof typeof colors;
export type AppointmentStatusTone = keyof typeof statusColors;

/** WCAG 2.x relative luminance of a #RRGGBB color. */
export function luminance(hex: string): number {
  const channels = [1, 3, 5].map((start) => parseInt(hex.slice(start, start + 2), 16) / 255);
  const [r, g, b] = channels.map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)) as [number, number, number];

  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** WCAG contrast ratio between two #RRGGBB colors (1 to 21). */
export function contrast(a: string, b: string): number {
  const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x) as [number, number];

  return (light + 0.05) / (dark + 0.05);
}

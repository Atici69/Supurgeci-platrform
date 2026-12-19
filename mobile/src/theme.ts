/** Süpürgeci kimliği: beyaz ve açık tonlar, kurumsal mavi, Poppins. */
export const colors = {
  primary: '#1d5fd1',
  primaryDark: '#164aa6',
  navy: '#0b1f3a',
  bg: '#f5f8fc',
  card: '#ffffff',
  line: '#e3e9f2',
  text: '#0f1c2e',
  muted: '#5d6b80',
  success: '#12805c',
  danger: '#c8312b',
  warning: '#b26a00',
  sale: '#e5484d',
};

export const font = {
  regular: 'Poppins_400Regular',
  medium: 'Poppins_500Medium',
  semibold: 'Poppins_600SemiBold',
  bold: 'Poppins_700Bold',
};

export const radius = { sm: 8, md: 12, lg: 18 };

export function money(v: number): string {
  const s = v.toFixed(2).split('.');
  const int = s[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return `${int},${s[1]} TL`;
}

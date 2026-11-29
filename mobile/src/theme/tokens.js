/**
 * Yorilife Team visual tokens.
 * Dark-mode values are copied from the ERP theme
 * (`frontend/src/styles/variable.css` `[data-bs-theme="dark"]` and the shared :root tokens that dark mode does not override).
 * Screens must use these tokens — do not hard-code colours.
 */
export const colors = {
  primary: '#3ec8cb',
  primaryRgb: '62, 200, 203',
  primary50: '#143033',
  primary100: '#1c4548',
  primary200: '#2f6d70',
  primary600: '#1a7f81',
  primary700: '#156769',
  primary800: '#0f4f50',
  onPrimary: '#ffffff',
  onSubtle: '#d7f7f7',
  link: '#3ec8cb',
  linkHover: '#8ef3f4',
  secondary: '#d5daf6',
  secondaryRgb: '213, 218, 246',
  secondary50: '#1c2144',
  secondary100: '#2c3468',
  secondaryFill: '#4c5694',
  onSecondary: '#ffffff',
  accent: '#ff7aa6',
  logoPlate: '#ffffff',
  text: '#e8eef3',
  textRgb: '232, 238, 243',
  textMuted: '#b7c3d0',
  textSubtle: '#8b9aab',
  placeholder: '#66768a',
  textInverse: '#ffffff',
  heading: '#f5f8fb',
  background: '#0e1419',
  surface: '#172027',
  surfaceMuted: '#1e2932',
  surfaceHover: '#24303a',
  border: '#31404c',
  borderStrong: '#425566',
  success: '#3dbe86',
  successRgb: '61, 190, 134',
  successBg: '#123328',
  successText: '#8ee0b8',
  warning: '#f0b429',
  warningRgb: '240, 180, 41',
  warningBg: '#3a2c0c',
  warningText: '#f6d48a',
  danger: '#d23c47',
  dangerRgb: '210, 60, 71',
  dangerBg: '#3a171b',
  dangerText: '#f7b4b8',
  info: '#7aa2f0',
  infoRgb: '122, 162, 240',
  infoBg: '#16233f',
  infoText: '#b9d0fa',
  overlay: 'rgba(0, 0, 0, 0.62)',
  violet: '#a78bfa',
  cyan: '#4cc9e4',
  focusRing: 'rgba(62, 200, 203, 0.35)',
}

export const space = {
  px: 1,
  0.5: 2,
  1: 4,
  2: 8,
  3: 12,
  4: 16,
  5: 20,
  6: 24,
  8: 32,
  10: 40,
  12: 48,
}

export const radius = {
  sm: 6,
  md: 10,
  lg: 14,
  pill: 999,
}

export const fontSize = {
  xs: 12,
  sm: 13,
  base: 14,
  md: 15,
  lg: 16,
  xl: 18,
  '2xl': 22,
  '3xl': 26,
}

export const fontWeight = {
  regular: '400',
  medium: '500',
  semibold: '600',
  bold: '700',
}

export const shadow = {
  sm: {
    shadowColor: '#000000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.5,
    shadowRadius: 3,
    elevation: 2,
  },
  md: {
    shadowColor: '#000000',
    shadowOffset: { width: 0, height: 8 },
    shadowOpacity: 0.45,
    shadowRadius: 24,
    elevation: 6,
  },
}

export const fontFace = {
  en: {
    regular: 'Poppins_400Regular',
    medium: 'Poppins_500Medium',
    semibold: 'Poppins_600SemiBold',
    bold: 'Poppins_700Bold',
  },
  gu: {
    regular: 'NotoSansGujarati_400Regular',
    medium: 'NotoSansGujarati_500Medium',
    semibold: 'NotoSansGujarati_600SemiBold',
    bold: 'NotoSansGujarati_700Bold',
  },
  hi: {
    regular: 'NotoSansDevanagari_400Regular',
    medium: 'NotoSansDevanagari_500Medium',
    semibold: 'NotoSansDevanagari_600SemiBold',
    bold: 'NotoSansDevanagari_700Bold',
  },
}

export function familyFor(language, weight = 'regular') {
  const pack = fontFace[language] || fontFace.en
  return pack[weight] || pack.regular
}

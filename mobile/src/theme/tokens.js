/**
 * Yorilife Team visual tokens.
 * Light and dark values follow the ERP tokens in frontend/src/styles/variable.css.
 * Screens use useTheme() so both modes stay in step. Do not hard-code colours.
 */

const light = {
  primary: '#24aeb1',
  primaryRgb: '36, 174, 177',
  primary50: '#e9f7f7',
  primary100: '#c9ecec',
  primary200: '#94d8d9',
  primary600: '#1a7f81',
  primary700: '#156769',
  primary800: '#0f4f50',
  primaryFill: '#0f5c5e',
  onPrimary: '#ffffff',
  onSubtle: '#0f4f50',
  link: '#1a7f81',
  linkHover: '#156769',
  secondary: '#373f85',
  secondaryRgb: '55, 63, 133',
  secondary50: '#eeeff7',
  secondary100: '#d5d8eb',
  secondaryFill: '#373f85',
  secondary800: '#222754',
  onSecondary: '#ffffff',
  accent: '#eb3a7b',
  logoPlate: '#ffffff',
  glassHighlight: 'rgba(255, 255, 255, 0.55)',
  text: '#1d2a38',
  textRgb: '29, 42, 56',
  textMuted: '#5f6b7e',
  textSubtle: '#5f6b7e',
  nav: '#243244',
  navMuted: '#3d4c5f',
  placeholder: '#6d788a',
  textInverse: '#ffffff',
  heading: '#1d2a38',
  background: '#f3f6f8',
  surface: '#ffffff',
  surfaceMuted: '#f0f4f7',
  surfaceHover: '#f3f8f8',
  glass: 'rgba(255, 255, 255, 0.64)',
  glassBorder: 'rgba(255, 255, 255, 0.86)',
  pageGradient: 'linear-gradient(165deg, #b7ebe8 0%, #d5e4fb 48%, #efe6f6 100%)',
  headerFrom: '#0e7c82',
  headerTo: '#24368f',
  border: '#e3e8ee',
  borderStrong: '#cfd7e1',
  success: '#1f8a5b',
  successRgb: '31, 138, 91',
  successBg: '#e7f5ee',
  successText: '#155c3d',
  successFill: '#0f5c3c',
  warning: '#d98e04',
  warningRgb: '217, 142, 4',
  warningBg: '#fdf4e3',
  warningText: '#7a5003',
  danger: '#d23c47',
  dangerRgb: '210, 60, 71',
  dangerBg: '#fbeaeb',
  dangerText: '#8c2730',
  info: '#3165c8',
  infoRgb: '49, 101, 200',
  infoBg: '#e9effa',
  infoText: '#234a93',
  overlay: 'rgba(29, 42, 56, 0.45)',
  violet: '#7048c8',
  cyan: '#0b87a6',
  focusRing: 'rgba(36, 174, 177, 0.35)',
  controlBg: '#f4fbfb',
  controlBorder: '#b7d6d6',
}

const dark = {
  primary: '#3ec8cb',
  primaryRgb: '62, 200, 203',
  primary50: '#143033',
  primary100: '#1c4548',
  primary200: '#2f6d70',
  primary600: '#1a7f81',
  primary700: '#156769',
  primary800: '#0f4f50',
  primaryFill: '#0f5c5e',
  onPrimary: '#ffffff',
  onSubtle: '#d7f7f7',
  link: '#3ec8cb',
  linkHover: '#8ef3f4',
  secondary: '#d5daf6',
  secondaryRgb: '213, 218, 246',
  secondary50: '#1c2144',
  secondary100: '#2c3468',
  secondaryFill: '#4c5694',
  secondary800: '#222754',
  onSecondary: '#ffffff',
  accent: '#ff7aa6',
  logoPlate: '#e7eef3',
  glassHighlight: 'rgba(255, 255, 255, 0.12)',
  text: '#e8eef3',
  textRgb: '232, 238, 243',
  textMuted: '#c5d0dc',
  textSubtle: '#9aabbb',
  nav: '#e8eef6',
  navMuted: '#c5d2de',
  placeholder: '#8b9aab',
  textInverse: '#ffffff',
  heading: '#f5f8fb',
  background: '#0e1419',
  surface: '#172027',
  surfaceMuted: '#1e2932',
  surfaceHover: '#24303a',
  glass: 'rgba(12, 20, 38, 0.55)',
  glassBorder: 'rgba(255, 255, 255, 0.26)',
  pageGradient: 'linear-gradient(165deg, #0b4c54 0%, #121a36 50%, #221848 100%)',
  headerFrom: '#0e7c82',
  headerTo: '#24368f',
  border: '#31404c',
  borderStrong: '#425566',
  success: '#3dbe86',
  successRgb: '61, 190, 134',
  successBg: '#123328',
  successText: '#8ee0b8',
  successFill: '#0f5c3c',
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
  controlBg: '#1b2c36',
  controlBorder: '#3d5a68',
}

function withDerived(base) {
  return {
    ...base,
    // Same colour as the Home page boxes (the Card on a phone is a solid surface).
    card: base.surface,
    cardBorder: base.border,
    // Quiet status badges: muted text on a light tint. Pending is grey, not orange or red.
    badgePendingBg: base.surfaceMuted,
    badgePendingFg: base.textMuted,
    badgePendingBorder: base.border,
    badgeSubmittedBg: base.primary50,
    badgeSubmittedFg: base.primary,
    badgeSubmittedBorder: base.primary100,
    buttonGradient: `linear-gradient(180deg, rgba(255,255,255,0.48) 0%, rgba(255,255,255,0.08) 42%, rgba(0,0,0,0.12) 100%), linear-gradient(135deg, ${base.headerFrom} 0%, ${base.headerTo} 100%)`,
  }
}

export const palettes = {
  light: withDerived(light),
  dark: withDerived(dark),
}

/** Dark palette kept for modules that have not moved to useTheme() yet. */
export const colors = palettes.dark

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
  sm: 8,
  md: 12,
  lg: 16,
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
    shadowOpacity: 0.18,
    shadowRadius: 3,
    elevation: 2,
  },
  md: {
    shadowColor: '#000000',
    shadowOffset: { width: 0, height: 8 },
    shadowOpacity: 0.22,
    shadowRadius: 18,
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

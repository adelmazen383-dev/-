export const Colors = {
  // Primary Thiqa Brand — Deep Emerald
  emerald950: '#022c22',
  emerald900: '#064e3b',
  emerald800: '#065f46',
  emerald700: '#047857',
  emerald600: '#059669',
  emerald500: '#10b981',
  emerald400: '#34d399',
  emerald200: '#a7f3d0',
  emerald100: '#d1fae5',
  emerald50: '#ecfdf5',

  // Luxury Electronic Invoice — Obsidian & Metallic Gold
  obsidian: '#141311',
  obsidianSoft: '#1f1d1a',
  gold: '#c8a464',
  goldBright: '#d4af37',
  goldChampagne: '#e5cfa0',
  goldBg: '#fdf8ee',

  // Neutrals
  canvas: '#f1f5f9',
  canvasSoft: '#f8fafc',
  surface: '#ffffff',
  border: '#e2e8f0',
  borderStrong: '#cbd5e1',
  ink: '#0f172a',
  inkSecondary: '#334155',
  inkMuted: '#64748b',
  inkLight: '#94a3b8',

  // Semantic States
  success: '#059669',
  successBg: '#ecfdf5',
  successBorder: '#a7f3d0',

  warning: '#d97706',
  warningText: '#92400e',
  warningBg: '#fffbeb',
  warningBorder: '#fde68a',

  danger: '#e11d48',
  dangerText: '#9f1239',
  dangerBg: '#fef2f2',
  dangerBorder: '#fecdd3',

  info: '#4f46e5',
  infoBg: '#eef2ff',
  infoBorder: '#c7d2fe',

  // Payment Brand Accents
  tabbyMint: '#3efeba',
  tamaraOrange: '#fb923c',
  tamaraBg: '#fff7ed',
  white: '#ffffff',
  black: '#000000',
} as const;

export const Fonts = {
  regular: 'Cairo_400Regular',
  medium: 'Cairo_500Medium',
  semiBold: 'Cairo_600SemiBold',
  bold: 'Cairo_700Bold',
  extraBold: 'Cairo_800ExtraBold',
  black: 'Cairo_900Black',
} as const;

export const Spacing = {
  xs: 4,
  sm: 8,
  md: 12,
  lg: 16,
  xl: 20,
  xxl: 24,
  xxxl: 32,
} as const;

export const Radii = {
  sm: 8,
  md: 12,
  lg: 16,
  xl: 20,
  xxl: 24,
  pill: 999,
} as const;

export const Shadows = {
  card: {
    shadowColor: '#0f172a',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.05,
    shadowRadius: 8,
    elevation: 2,
  },
  elevated: {
    shadowColor: '#064e3b',
    shadowOffset: { width: 0, height: 6 },
    shadowOpacity: 0.14,
    shadowRadius: 16,
    elevation: 5,
  },
} as const;

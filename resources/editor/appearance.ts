import { computed, readonly, ref } from 'vue'
import registry from './themes.json'

export type ThemeId = keyof typeof registry.themes
export type ColorScheme = keyof typeof registry.schemes

type Theme = { label: string; navigator: 'layers-first' | 'palette-first' | 'trays' | 'raised'; zoom: 'header' | 'footer' | 'dock' | 'stage' }
export const themes: Readonly<Record<ThemeId, Theme>> = registry.themes as Readonly<Record<ThemeId, Theme>>
export const schemes: Readonly<Record<ColorScheme, string>> = registry.schemes

function isTheme(value: unknown): value is ThemeId {
  return typeof value === 'string' && Object.hasOwn(themes, value)
}

function isScheme(value: unknown): value is ColorScheme {
  return typeof value === 'string' && Object.hasOwn(schemes, value)
}

type StorageAccess = () => Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>

export function useEditorAppearance(root: Pick<HTMLElement, 'dataset'>, scope: string | undefined, storage: StorageAccess = () => window.localStorage) {
  const defaultTheme = isTheme(root.dataset.paEditorTheme) ? root.dataset.paEditorTheme : 'workbench'
  const defaultScheme = isScheme(root.dataset.paTheme) ? root.dataset.paTheme : 'system'
  const prefix = scope && /^[0-9a-f]{64}$/.test(scope) ? `pageassembly:appearance:v1:${scope}:` : undefined

  function read(preference: 'theme' | 'scheme') {
    try { return prefix ? storage().getItem(prefix + preference) : null } catch { return null }
  }

  function write(preference: 'theme' | 'scheme', value: string | null) {
    if (!prefix) return
    try {
      if (value === null) storage().removeItem(prefix + preference)
      else storage().setItem(prefix + preference, value)
    } catch { /* The current session can still switch appearance. */ }
  }

  const savedTheme = read('theme')
  const savedScheme = read('scheme')
  const themeOverride = ref(isTheme(savedTheme) ? savedTheme : null)
  const schemeOverride = ref(isScheme(savedScheme) ? savedScheme : null)
  const theme = computed(() => themeOverride.value ?? defaultTheme)
  const scheme = computed(() => schemeOverride.value ?? defaultScheme)

  function setTheme(id: ThemeId | null) {
    if (id !== null && !isTheme(id)) return
    themeOverride.value = id
    root.dataset.paEditorTheme = theme.value
    write('theme', id)
  }

  function setScheme(mode: ColorScheme | null) {
    if (mode !== null && !isScheme(mode)) return
    schemeOverride.value = mode
    root.dataset.paTheme = scheme.value
    write('scheme', mode)
  }

  root.dataset.paEditorTheme = theme.value
  root.dataset.paTheme = scheme.value

  return {
    theme, scheme,
    layout: computed(() => themes[theme.value]),
    themeOverride: readonly(themeOverride), schemeOverride: readonly(schemeOverride),
    setTheme, setScheme,
  }
}

export type EditorAppearance = ReturnType<typeof useEditorAppearance>

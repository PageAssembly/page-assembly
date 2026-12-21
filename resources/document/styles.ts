import manifest from './styles.json'
import type { Breakpoints, DesignTokens, Document, Element, Json, StyleState, Viewport } from './document'

type Target = keyof typeof manifest.targets
type TokenGroup = keyof DesignTokens
export const viewports = manifest.viewports as Viewport[]
export const states = manifest.states as StyleState[]
export const breakpoints = (settings?: Document['settings'], defaults?: Document['settings']): Breakpoints =>
  settings?.breakpoints ?? defaults?.breakpoints ?? manifest.breakpoints

export function tokens(settings: Document['settings'], group: TokenGroup, defaults?: Document['settings']): Record<string, string> {
  return { ...manifest.tokens[group], ...defaults?.tokens?.[group], ...settings.tokens?.[group] }
}

type Declarations = Record<string, Json | undefined>
const declarations = Object.entries(manifest.declarations)
type Design = Record<TokenGroup, Record<string, string>>

export function designTokens(settings: Document['settings'], defaults?: Document['settings']): Design {
  return { colors: tokens(settings, 'colors', defaults), fonts: tokens(settings, 'fonts', defaults) }
}

function resolveDeclaration(values: Declarations, key: string, format: string, tokenKey: string | undefined, design: Design) {
  const name = tokenKey === undefined ? undefined : values[tokenKey]
  const group = design[format === 'font' ? 'fonts' : 'colors']
  if (typeof name === 'string' && Object.hasOwn(group, name)) return { value: group[name], token: name }
  return { value: values[key], token: undefined }
}

/** Resolves the selected state over normal, with only the edited key removed. */
export function inherited(node: Element, viewport: Viewport, state: StyleState, key: string, design: Design): Json | undefined {
  const declaration = declarations.find(([literal, rule]) => literal === key || rule[3] === key)
  if (!declaration) return
  const [literal, [, , format, tokenKey]] = declaration
  const widths = viewports.slice(0, viewports.indexOf(viewport) + 1).reverse()
  for (const candidate of state === 'default' ? [state] : [state, 'default'] as const) {
    for (const width of widths) {
      const slot = node.styles[width]?.[candidate]
      if (!slot) continue
      const values = width === viewport && candidate === state ? { ...slot, [key]: undefined } : slot
      const resolved = resolveDeclaration(values, literal, format, tokenKey, design)
      if (resolved.value !== undefined) return key === literal ? resolved.value : resolved.token
    }
  }
}

function font(value: string) {
  return manifest.genericFonts.includes(value) ? value : `"${value}"`
}

function cssValue(format: string, value: Json): string {
  switch (format) {
    case 'dimension': {
      const dimension = value as { value: number; unit: string }
      return `${dimension.value}${dimension.unit}`
    }
    case 'font': return font(String(value))
    case 'px': return `${value}px`
    case 'tenths': return String(Number(value) / 10)
    case 'shadow': return manifest.shadows[value as keyof typeof manifest.shadows]
    case 'visibility': return value === 'hidden' ? 'none' : 'revert'
    case 'layout': return value === 'row' ? 'flex' : 'grid'
    default: return String(value)
  }
}

/** Receives the normalized document from decodeDocument. */
export function compileStyles(tree: Document, defaults?: Document['settings']): string {
  const scope = `[data-pa-document="${tree.document_id}"]`
  const design = designTokens(tree.settings, defaults)
  const limits = breakpoints(tree.settings, defaults)

  function rules(nodes: Element[], viewport: Viewport, state: StyleState): string {
    let output = ''
    for (const node of nodes) {
      const values = node.styles[viewport]?.[state]
      if (values) {
        const selector = `${scope} [data-node="${node.id}"]${manifest.pseudo[state]}`
        const groups: Record<Target, string> = { node: '', content: '', children: '', heading: '' }
        for (const [key, [target, property, format, tokenKey]] of declarations) {
          const { value } = resolveDeclaration(values, key, format, tokenKey, design)
          if (value === undefined) continue
          groups[target as Target] += `${property}:${cssValue(format, value)};`
          if (key === 'font_size' || key === 'font_weight') groups.heading += `${property}:inherit;`
          if (format === 'layout') {
            groups.children += `--pa-layout:${value};grid-template-columns:${value === 'grid' ? 'repeat(var(--pa-columns,2),minmax(0,1fr))' : 'none'};`
          }
        }
        for (const [target, declarations] of Object.entries(groups)) {
          if (declarations) output += `${selector}${manifest.targets[target as Target]}{${declarations}}`
        }
      }
      output += rules(node.children, viewport, state)
    }
    return output
  }

  return states.flatMap(state => viewports.map(viewport => {
    const css = rules(tree.elements, viewport, state)
    return css && viewport !== 'desktop' ? `@media(max-width:${limits[viewport]}px){${css}}` : css
  })).join('')
}

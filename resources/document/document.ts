import schema from './v1.schema.json'

export type Json = null | boolean | number | string | Json[] | { [key: string]: Json }
export type Viewport = 'desktop' | 'tablet' | 'mobile'
export type StyleState = 'default' | 'hover' | 'focus'
export type Declarations = Record<string, Json>
export type Styles = Partial<Record<Viewport, Partial<Record<StyleState, Declarations>>>>
export type Breakpoints = { tablet: number; mobile: number }
export type DesignTokens = { colors?: Record<string, string>; fonts?: Record<string, string> }
export type Element = {
  id: string
  type: string
  widget_version: number
  props: Record<string, Json>
  styles: Styles
  children: Element[]
}
export type Document = { schema_version: 1; document_id: string; settings: { title?: string; breakpoints?: Breakpoints; tokens?: DesignTokens }; elements: Element[] }
export const limits = Object.freeze(schema['x-pageassembly'].limits)

export class InvalidDocument extends Error {
  constructor(public readonly path: string, public readonly reason: string) {
    super(`Invalid document at ${path}: ${reason}.`)
  }
}

type Rule = {
  $ref?: string
  const?: number
  enum?: (string | number)[]
  type?: string
  required?: string[]
  properties?: Record<string, Rule>
  additionalProperties?: boolean | Rule
  propertyNames?: Rule
  maxProperties?: number
  items?: Rule
  maxItems?: number
  minimum?: number
  maximum?: number
  maxLength?: number
  pattern?: string
}

type Widget = { children: boolean; props: Rule; defaults: Record<string, string | number> }
const widgets: Record<string, Record<number, Widget>> = schema['x-pageassembly'].widgets
const definitions: Record<string, Rule> = schema.$defs

function object(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function validate(value: unknown, rule: Rule, path: string): void {
  if (rule.$ref) {
    validate(value, definitions[rule.$ref.slice(8)], path)
    return
  }

  function fail(reason: string): never {
    throw new InvalidDocument(path || '/', reason)
  }

  if (rule.const !== undefined && value !== rule.const) fail('unsupported_version')
  if (rule.enum && !rule.enum.some(option => option === value)) fail('option')
  if (rule.type === 'object' && !object(value)
    || rule.type === 'array' && !Array.isArray(value)
    || rule.type === 'integer' && (typeof value !== 'number' || !Number.isInteger(value))
    || rule.type === 'boolean' && typeof value !== 'boolean'
    || rule.type === 'string' && typeof value !== 'string') fail('type')

  if (Array.isArray(value) && rule.items) {
    if (rule.maxItems !== undefined && value.length > rule.maxItems) fail('node_limit')
    const itemRule = rule.items
    value.forEach((item, index) => validate(item, itemRule, `${path}/${index}`))
  }
  if (object(value)) {
    if (rule.maxProperties !== undefined && Object.keys(value).length > rule.maxProperties) fail('length')
    for (const field of rule.required ?? []) {
      if (!Object.hasOwn(value, field)) throw new InvalidDocument(`${path}/${field}`, 'required')
    }
    for (const [field, property] of Object.entries(value)) {
      const at = `${path}/${field.replaceAll('~', '~0').replaceAll('/', '~1')}`
      if (rule.propertyNames) validate(field, rule.propertyNames, at)
      const child = rule.properties && Object.hasOwn(rule.properties, field) ? rule.properties[field] : rule.additionalProperties
      if (child === false) throw new InvalidDocument(at, 'unknown_field')
      if (child && child !== true) validate(property, child, at)
    }
  }
  if (typeof value === 'number' && rule.minimum !== undefined && rule.maximum !== undefined
    && (value < rule.minimum || value > rule.maximum)) fail('range')
  if (typeof value === 'string') {
    if (rule.maxLength !== undefined && [...value].length > rule.maxLength) fail('length')
    // A final newline is not part of a valid identifier or color.
    if (rule.pattern && !new RegExp(rule.pattern.replace(/\$$/, '(?![\\s\\S])')).test(value)) fail('format')
  }
}

function checkJsonTokens(json: string): void {
  let depth = 0
  // Inspect strings and containers even when a later object member shadows them.
  for (const [token, isKey] of json.matchAll(/"(?:[^"\\]|\\.)*"(\s*:)?|[[\]{}]/g)) {
    if (token === '{' || token === '[') {
      if (++depth >= limits.jsonDepth) throw new InvalidDocument('/', 'json_depth')
    } else if (token === '}' || token === ']') {
      depth--
    } else if (token.includes('\\u')) {
      const value: string = JSON.parse(isKey ? token.slice(0, -1) : token)
      if (!wellFormed(value) || isKey && value.startsWith('\0')) {
        throw new InvalidDocument('/', 'invalid_json')
      }
    }
  }
}

function normalizeNumbers(value: Json): Json {
  if (typeof value === 'number') {
    if (!Number.isFinite(value)) throw new InvalidDocument('/', 'invalid_json')
    if (Math.abs(value) > Number.MAX_SAFE_INTEGER) throw new InvalidDocument('/', 'number_range')
    return value === 0 ? 0 : value
  }
  if (Array.isArray(value)) {
    return value.map(normalizeNumbers)
  }
  if (value !== null && typeof value === 'object') {
    for (const [key, child] of Object.entries(value)) value[key] = normalizeNumbers(child)
  }
  return value
}

function wellFormed(value: string) {
  return ![...value].some(char => char.length === 1 && char.charCodeAt(0) >= 0xd800 && char.charCodeAt(0) <= 0xdfff)
}

export function decodeDocument(json: string): Document {
  function checkBytes(text: string) {
    if (new TextEncoder().encode(text).length > limits.bytes) throw new InvalidDocument('/', 'payload_limit')
  }

  checkBytes(json)
  if (!wellFormed(json)) throw new InvalidDocument('/', 'invalid_json')
  let parsed: Json
  try {
    parsed = JSON.parse(json)
  } catch {
    throw new InvalidDocument('/', 'invalid_json')
  }
  checkJsonTokens(json)
  parsed = normalizeNumbers(parsed)
  validate(parsed, schema, '')
  const draft = parsed as Document
  const breakpoints = draft.settings.breakpoints
  if (breakpoints && breakpoints.mobile >= breakpoints.tablet) throw new InvalidDocument('/settings/breakpoints/mobile', 'range')
  const ids = new Set<string>()

  function normalize(nodes: Element[], path: string, depth: number) {
    for (const [index, node] of nodes.entries()) {
      const at = `${path}/${index}`
      if (depth > limits.depth) throw new InvalidDocument(at, 'depth_limit')
      if (ids.has(node.id)) throw new InvalidDocument(`${at}/id`, 'duplicate_id')
      if (ids.size >= limits.nodes) throw new InvalidDocument(at, 'node_limit')
      ids.add(node.id)

      const widget = Object.hasOwn(widgets, node.type) ? widgets[node.type][node.widget_version] : undefined
      if (widget) {
        if (!widget.children && node.children.length > 0) throw new InvalidDocument(`${at}/children`, 'invalid_nesting')
        validate(node.props, widget.props, `${at}/props`)
        node.props = { ...widget.defaults, ...node.props }
      }
      normalize(node.children, `${at}/children`, depth + 1)
    }
  }

  normalize(draft.elements, '/elements', 1)
  checkBytes(JSON.stringify(draft))
  return draft
}

export function fieldRule(node: Element, binding: 'props' | 'styles', key: string): Rule {
  const parent = binding === 'styles'
    ? definitions.declarations
    : widgets[node.type]?.[node.widget_version]?.props
  return resolveRule(parent?.properties?.[key])
}

export function resolveRule(rule?: Rule): Rule {
  return rule?.$ref ? definitions[rule.$ref.slice(8)] : rule ?? {}
}

export function propDefault(node: Element, key: string): Json | undefined {
  return widgets[node.type]?.[node.widget_version]?.defaults[key]
}

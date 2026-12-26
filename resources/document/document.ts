import legacy from './v1.schema.json'
import schema from './v2.schema.json'
import { registeredWidget } from '../editor/widgets'
import { migrateSegments, type RichNode } from './rich-text'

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
export type Document = { schema_version: 2; document_id: string; settings: { title?: string; breakpoints?: Breakpoints; tokens?: DesignTokens }; elements: Element[] }
export const limits = Object.freeze(schema['x-pageassembly'].limits)

export class InvalidDocument extends Error {
  constructor(public readonly path: string, public readonly reason: string) {
    super(`Invalid document at ${path}: ${reason}.`)
  }
}

export type Rule = {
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

type Widget = { children: boolean; props: Rule; defaults: Record<string, Json> }
const definitions: Record<string, Rule> = schema.$defs

function object(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function validate(value: unknown, rule: Rule, path: string, defs: Record<string, Rule> = definitions): void {
  if (rule.$ref) {
    validate(value, defs[rule.$ref.slice(8)], path, defs)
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
    value.forEach((item, index) => validate(item, itemRule, `${path}/${index}`, defs))
  }
  if (object(value)) {
    if (rule.maxProperties !== undefined && Object.keys(value).length > rule.maxProperties) fail('length')
    for (const field of rule.required ?? []) {
      if (!Object.hasOwn(value, field)) throw new InvalidDocument(`${path}/${field}`, 'required')
    }
    for (const [field, property] of Object.entries(value)) {
      const at = `${path}/${field.replaceAll('~', '~0').replaceAll('/', '~1')}`
      if (rule.propertyNames) validate(field, rule.propertyNames, at, defs)
      const child = rule.properties && Object.hasOwn(rule.properties, field) ? rule.properties[field] : rule.additionalProperties
      if (child === false) throw new InvalidDocument(at, 'unknown_field')
      if (child && child !== true) validate(property, child, at, defs)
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
  const upgrading = object(parsed) && parsed.schema_version === 1
  const contract = upgrading ? legacy : schema
  const rules: Record<string, Rule> = contract.$defs
  const legacyWidgets: Record<string, Record<number, Widget>> = legacy['x-pageassembly'].widgets
  validate(parsed, contract, '', rules)
  if (upgrading && new TextEncoder().encode(json).length > legacy['x-pageassembly'].limits.bytes) {
    throw new InvalidDocument('/', 'payload_limit')
  }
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

      const widget = upgrading
        ? (Object.hasOwn(legacyWidgets, node.type) ? legacyWidgets[node.type][node.widget_version] : undefined)
        : registeredWidget(node)
      if (widget) {
        if (!widget.children && node.children.length > 0) throw new InvalidDocument(`${at}/children`, 'invalid_nesting')
        for (const [key, value] of Object.entries(widget.defaults)) {
          if (!Object.hasOwn(node.props, key)) node.props[key] = structuredClone(value)
        }
        validate(node.props, widget.props, `${at}/props`, rules)
        if (!upgrading && node.type === 'pageassembly:text' && node.widget_version === 1 && node.props.rich_text !== undefined) {
          validateRichText(node.props.rich_text as RichNode, `${at}/props/rich_text`)
        }
      }
      normalize(node.children, `${at}/children`, depth + 1)
    }
  }

  normalize(draft.elements, '/elements', 1)
  if (upgrading) {
    if (new TextEncoder().encode(JSON.stringify(draft)).length > legacy['x-pageassembly'].limits.bytes) {
      throw new InvalidDocument('/', 'payload_limit')
    }
    function upgrade(nodes: Element[]) {
      for (const node of nodes) {
        if (node.type === 'pageassembly:text' && node.widget_version === 1 && Array.isArray(node.props.rich_text)) {
          node.props.rich_text = migrateSegments(node.props.rich_text as { text: string; mark: string }[])
        }
        upgrade(node.children)
      }
    }
    upgrade(draft.elements)
    draft.schema_version = 2
    return decodeDocument(JSON.stringify(draft))
  }
  checkBytes(JSON.stringify(draft))
  return draft
}

type RichRule = { children?: string[]; minChildren?: number; attrs?: Record<string, Rule>; requiredAttrs?: string[]; first?: string; inline?: boolean; plain?: boolean }
const richSpec = schema['x-pageassembly'].richText
const richNodes: Record<string, RichRule> = richSpec.nodes
const richMarks: Record<string, Record<string, Rule>> = richSpec.marks

function validateRichText(root: RichNode, path: string): void {
  let count = 0
  let text = 0

  function visit(node: RichNode, at: string, depth: number) {
    if (depth > richSpec.maxDepth) throw new InvalidDocument(at, 'depth_limit')
    if (++count > richSpec.maxNodes) throw new InvalidDocument(at, 'node_limit')
    if (!Object.hasOwn(richNodes, node.type)) throw new InvalidDocument(`${at}/type`, 'option')
    const rule = richNodes[node.type]
    validate(node.attrs ?? {}, {
      type: 'object', properties: rule.attrs, required: rule.requiredAttrs, additionalProperties: false,
    }, `${at}/attrs`)
    if (node.type === 'text') {
      if (!node.text) throw new InvalidDocument(`${at}/text`, 'length')
      text += [...node.text].length
      if (text > richSpec.maxText) throw new InvalidDocument(`${at}/text`, 'length')
    } else if (node.text !== undefined) {
      throw new InvalidDocument(`${at}/text`, 'unknown_field')
    }

    const marks = node.marks ?? []
    if (node.marks && !rule.inline) throw new InvalidDocument(`${at}/marks`, 'unknown_field')
    const seen = new Set<string>()
    for (const [index, mark] of marks.entries()) {
      const current = `${at}/marks/${index}`
      if (!Object.hasOwn(richMarks, mark.type) || seen.has(mark.type) || mark.type === 'code' && marks.length > 1) {
        throw new InvalidDocument(`${current}/type`, 'option')
      }
      seen.add(mark.type)
      const attrs = richMarks[mark.type]
      validate(mark.attrs ?? {}, {
        type: 'object', properties: attrs, required: Object.keys(attrs), additionalProperties: false,
      }, `${current}/attrs`)
    }

    const children = node.content ?? []
    if (children.length < (rule.minChildren ?? 0) || rule.first && children[0]?.type !== rule.first
      || node.content && !rule.children) throw new InvalidDocument(`${at}/content`, 'invalid_nesting')
    for (const [index, child] of children.entries()) {
      const current = `${at}/content/${index}`
      if (!rule.children?.includes(child.type) || rule.plain && child.marks?.length) {
        throw new InvalidDocument(current, 'invalid_nesting')
      }
      visit(child, current, depth + 1)
    }
  }

  visit(root, path, 1)
}

export function fieldRule(node: Element, binding: 'props' | 'styles', key: string): Rule {
  const parent = binding === 'styles'
    ? definitions.declarations
    : registeredWidget(node)?.props
  return resolveRule(parent?.properties?.[key])
}

export function resolveRule(rule?: Rule): Rule {
  return rule?.$ref ? definitions[rule.$ref.slice(8)] : rule ?? {}
}

export function propDefault(node: Element, key: string): Json | undefined {
  return registeredWidget(node)?.defaults[key]
}

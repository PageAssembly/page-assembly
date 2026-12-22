import { decodeDocument, limits, type Document, type Element, type Json } from '../document/document'
import { randomUuid } from '../document/uuid'

export const widgetTypes = ['container', 'heading', 'text', 'image', 'button'] as const
export type WidgetType = typeof widgetTypes[number]
export type Location = { parent: string | null; index: number }
export type Source = { kind: 'insert'; type: WidgetType } | { kind: 'move'; id: string }
export type Target = { id: string | null; side: 'before' | 'after' | 'inside'; axis: 'x' | 'y' }
export type MoveDirection = 'up' | 'down' | 'in' | 'out'
export type Row = { node: Element; depth: number }

export function knownType(node: Element): WidgetType | undefined {
  return node.widget_version === 1 ? widgetTypes.find(type => type === node.type) : undefined
}

export function acceptsChildren(node: Element): boolean {
  const type = knownType(node)
  return type === undefined || type === 'container'
}

export function rows(nodes: Element[], depth = 1): Row[] {
  return nodes.flatMap(node => [{ node, depth }, ...rows(node.children, depth + 1)])
}

export function locate(nodes: Element[], id: string, parent: string | null = null, depth = 1):
  (Location & { node: Element; list: Element[]; depth: number }) | undefined {
  for (const [index, node] of nodes.entries()) {
    if (node.id === id) return { node, list: nodes, parent, index, depth }
    const child = locate(node.children, id, node.id, depth + 1)
    if (child) return child
  }
}

export function newWidget(type: WidgetType): Element {
  const text = { heading: { text: 'Heading', level: 2 }, text: { text: 'Write something here.' }, button: { label: 'Button' } }
  const props: Record<string, Json> = type in text ? { ...text[type as keyof typeof text] } : {}
  return { id: randomUuid(), type, widget_version: 1, props, styles: {}, children: [] }
}

export function copyNode(node: Element): Element {
  const copy = structuredClone(node)
  for (const row of rows([copy])) row.node.id = randomUuid()
  return copy
}

export function normalize(document: Document): Document {
  return decodeDocument(JSON.stringify(document))
}

// Canonical object member order has no meaning. Keep array order for tree and opaque props.
export function documentKey(document: Document): string {
  return JSON.stringify(document, (_, value: unknown) => {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return value
    return Object.fromEntries(Object.entries(value).sort(([a], [b]) => a < b ? -1 : a > b ? 1 : 0))
  })
}

export function eligibleLocation(tree: Document, source: Source, to: Location): boolean {
  const parent = to.parent === null ? null : locate(tree.elements, to.parent)
  const list = parent?.node.children ?? tree.elements
  if (to.parent !== null && (!parent || !acceptsChildren(parent.node))) return false
  if (!Number.isInteger(to.index) || to.index < 0 || to.index > list.length) return false
  if (source.kind === 'insert') {
    return (parent?.depth ?? 0) < limits.depth && rows(tree.elements).length < limits.nodes
  }
  const from = locate(tree.elements, source.id)
  if (!from) return false
  if (to.parent !== null && locate([from.node], to.parent)) return false
  if (from.parent === to.parent && (from.index === to.index || from.index + 1 === to.index)) return false
  return rows([from.node]).every(row => row.depth + (parent?.depth ?? 0) <= limits.depth)
}

export function dropLocation(tree: Document, source: Source, target: Target): Location | undefined {
  const entry = target.id === null ? null : locate(tree.elements, target.id)
  if (target.id !== null && !entry) return
  const to = target.side === 'inside'
    ? { parent: target.id, index: (entry?.node.children ?? tree.elements).length }
    : entry && { parent: entry.parent, index: entry.index + Number(target.side === 'after') }
  if (to && eligibleLocation(tree, source, to)) return to
}

export function applyLocation(tree: Document, source: Source, to: Location): string | undefined {
  if (!eligibleLocation(tree, source, to)) return
  const destination = to.parent === null ? tree.elements : locate(tree.elements, to.parent)?.node.children
  if (!destination) return
  if (source.kind === 'insert') {
    const node = newWidget(source.type)
    destination.splice(to.index, 0, node)
    return node.id
  }
  const from = locate(tree.elements, source.id)
  if (!from) return
  from.list.splice(from.index, 1)
  destination.splice(to.index - Number(from.list === destination && from.index < to.index), 0, from.node)
  return from.node.id
}

export function keyboardLocation(tree: Document, id: string, direction: MoveDirection): Location | undefined {
  const from = locate(tree.elements, id)
  if (!from) return
  if (direction === 'up' && from.index > 0) return { parent: from.parent, index: from.index - 1 }
  if (direction === 'down' && from.index + 1 < from.list.length) return { parent: from.parent, index: from.index + 2 }
  if (direction === 'in' && from.index > 0) {
    const parent = from.list[from.index - 1]
    return { parent: parent.id, index: parent.children.length }
  }
  const parent = from.parent === null ? undefined : locate(tree.elements, from.parent)
  if (direction === 'out' && parent) return { parent: parent.parent, index: parent.index + 1 }
}

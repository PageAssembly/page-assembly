import type { Element, Json, Rule } from '../document/document'
import type { Tab } from './controls/types'

export type WidgetType = string
export type CanvasProjection = 'container' | 'heading' | 'text' | 'image' | 'button'
export type WidgetMetadata = {
  id: WidgetType
  version: number
  label: string
  category: string
  paletteOrder: number
  icon: string
  children: boolean
  controls: Tab[]
  props: Rule
  defaults: Record<string, Json>
  insertion: Record<string, Json>
  dependencies: Record<string, number>
  canvas: CanvasProjection | null
}

const byId = new Map<string, Map<number, WidgetMetadata>>()
const latest = new Map<string, WidgetMetadata>()

export function configureWidgets(widgets: WidgetMetadata[]) {
  byId.clear()
  latest.clear()
  for (const widget of widgets) {
    const versions = byId.get(widget.id) ?? new Map<number, WidgetMetadata>()
    versions.set(widget.version, widget)
    byId.set(widget.id, versions)
    if ((latest.get(widget.id)?.version ?? 0) < widget.version) latest.set(widget.id, widget)
  }
}

export function registeredWidget(node: Pick<Element, 'type' | 'widget_version'>) {
  return byId.get(node.type)?.get(node.widget_version)
}

export function latestWidget(id: string) {
  return latest.get(id)
}

export function paletteCategories() {
  const groups = new Map<string, WidgetMetadata[]>()
  for (const widget of [...latest.values()].sort((a, b) => a.paletteOrder - b.paletteOrder)) {
    const group = groups.get(widget.category) ?? []
    group.push(widget)
    groups.set(widget.category, group)
  }
  return groups
}

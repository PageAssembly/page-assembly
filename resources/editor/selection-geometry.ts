import { record } from './bridge'

export type Edges = { left: number; top: number; right: number; bottom: number }
export type Observation = { request: number; node: string | null; version: number }
export type SelectionGeometry = Omit<Observation, 'node'> & {
  kind: 'selection-geometry'
  node: string
  viewport: { width: number; height: number }
  rect: Edges | null
}

const maxViewport = 32768

export function observation(value: Record<string, unknown>, version: number): value is Record<string, unknown> & Observation {
  return typeof value.request === 'number' && Number.isSafeInteger(value.request) && value.request > 0
    && value.version === version && (value.node === null || typeof value.node === 'string')
}

export function clip(rect: Edges, bounds: Edges): Edges | null {
  const left = Math.max(rect.left, bounds.left)
  const top = Math.max(rect.top, bounds.top)
  const right = Math.min(rect.right, bounds.right)
  const bottom = Math.min(rect.bottom, bounds.bottom)
  return left < right && top < bottom ? { left, top, right, bottom } : null
}

export function readGeometry(value: Record<string, unknown>, current: Observation): SelectionGeometry | undefined {
  if (value.kind !== 'selection-geometry' || !observation(value, current.version) || !current.node
    || value.node !== current.node || value.request !== current.request || !record(value.viewport)) return
  const { width, height } = value.viewport
  if (typeof width !== 'number' || typeof height !== 'number'
    || !Number.isInteger(width) || !Number.isInteger(height)
    || width < 0 || width > maxViewport || height < 0 || height > maxViewport) return
  const { rect } = value
  if (rect === null) return { kind: value.kind, request: current.request, node: current.node, version: current.version, viewport: { width, height }, rect }
  if (!record(rect)) return
  const { left, top, right, bottom } = rect
  if (typeof left !== 'number' || typeof top !== 'number' || typeof right !== 'number' || typeof bottom !== 'number'
    || ![left, top, right, bottom].every(Number.isFinite)
    || left < 0 || top < 0 || right > width || bottom > height || left >= right || top >= bottom) return
  return { kind: value.kind, request: current.request, node: current.node, version: current.version, viewport: { width, height },
    rect: { left, top, right, bottom } }
}

export function clientBox(element: HTMLElement): Edges {
  const rect = element.getBoundingClientRect()
  const left = rect.left + element.clientLeft
  const top = rect.top + element.clientTop
  return { left, top, right: left + element.clientWidth, bottom: top + element.clientHeight }
}

// The frame has no border and is uniformly scaled around its top-left corner, as in the drag bridge.
export function translateGeometry(rect: Edges, frame: Edges, frameWidth: number, workspace: Edges, hostViewport: Edges): Edges | null {
  const scale = (frame.right - frame.left) / frameWidth
  if (!Number.isFinite(scale) || scale <= 0) return null
  const visibleFrame = clip(frame, workspace)
  const visible = visibleFrame && clip(visibleFrame, hostViewport)
  return visible && clip({
    left: frame.left + rect.left * scale,
    right: frame.left + rect.right * scale,
    top: frame.top + rect.top * scale,
    bottom: frame.top + rect.bottom * scale,
  }, visible)
}

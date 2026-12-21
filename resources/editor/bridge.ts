import type { Target } from './commands'
import type { Point } from './drag'

export type Gesture = { id: string; version: number }
export type FrameAction = Gesture & Point & { node: string; action: 'start' | 'move' | 'end' | 'cancel' }

export function record(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}

export function gesture(value: Record<string, unknown>): value is Record<string, unknown> & Gesture {
  return typeof value.id === 'string' && value.id.length <= 64 && Number.isSafeInteger(value.version)
}

export function point(value: Record<string, unknown>): value is Record<string, unknown> & Point {
  return typeof value.x === 'number' && Number.isFinite(value.x) && typeof value.y === 'number' && Number.isFinite(value.y)
}

export function target(value: unknown): value is Target {
  return record(value) && (value.id === null || typeof value.id === 'string')
    && (value.side === 'before' || value.side === 'after' || value.side === 'inside')
    && (value.axis === 'x' || value.axis === 'y')
}

export function mark(name: string, start: number) {
  const label = `pageassembly:${name}`
  if (performance.getEntriesByName(label).length >= 256) performance.clearMeasures(label)
  performance.measure(label, { start, end: performance.now() })
}

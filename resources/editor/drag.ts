import type { Target } from './commands'

export type Layout = 'stack' | 'row' | 'grid'
type Box = { left: number; top: number; width: number; height: number }
export type Point = { x: number; y: number }

export function contains(box: Box, { x, y }: Point): boolean {
  return x >= box.left && x < box.left + box.width && y >= box.top && y < box.top + box.height
}

export function zone(id: string, rect: Box, point: Point, layout: Layout, inside: boolean): Target {
  const horizontal = (point.x - rect.left) / Math.max(1, rect.width)
  const vertical = (point.y - rect.top) / Math.max(1, rect.height)
  if (inside && vertical > .23 && vertical < .77 && (layout === 'stack' || horizontal > .23 && horizontal < .77)) {
    return { id, side: 'inside', axis: 'y' }
  }
  const axis = layout === 'stack' || layout === 'grid' && (vertical < 0 || vertical > 1) ? 'y' : 'x'
  return { id, axis, side: (axis === 'x' ? horizontal : vertical) < .5 ? 'before' : 'after' }
}

export function gridTarget(items: { id: string; rect: Box }[], point: Point): Target | undefined {
  const rows: (typeof items)[] = []
  for (const item of items) {
    const row = rows.at(-1)
    if (row && Math.abs(row[0].rect.top - item.rect.top) < 2) row.push(item)
    else rows.push([item])
  }
  if (!rows.length) return
  const row = rows.reduce((nearest, current) => {
    const distance = (group: typeof items) => {
      const top = group[0].rect.top
      const bottom = Math.max(...group.map(({ rect }) => rect.top + rect.height))
      return Math.max(top - point.y, point.y - bottom, 0)
    }
    return distance(current) < distance(nearest) ? current : nearest
  })
  const before = row.find(({ rect }) => point.x < rect.left + rect.width / 2)
  if (before) return { id: before.id, side: 'before', axis: 'x' }
  return { id: row.at(-1)!.id, side: 'after', axis: 'x' }
}

export function scrollSpeed(position: number, start: number, length: number): number {
  const edge = Math.min(42, length / 4)
  if (edge <= 0) return 0
  if (position < start + edge) return -Math.min(24, Math.ceil((start + edge - position) / edge * 24))
  if (position > start + length - edge) return Math.min(24, Math.ceil((position - start - length + edge) / edge * 24))
  return 0
}

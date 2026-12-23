import { computed, onUnmounted, shallowRef } from 'vue'
import { clientBox, clip, readGeometry, translateGeometry, type Edges, type Observation, type SelectionGeometry } from './selection-geometry'

type Source = {
  frame: HTMLIFrameElement | null
  workspace: HTMLElement | null
  node: string | null
  version: number
  viewport: string
}

const toolbarWidth = 148
const toolbarHeight = 40
const gap = 4

function toolbarPosition(anchor: Edges, bounds: Edges) {
  const above = anchor.top - toolbarHeight - gap
  const below = anchor.bottom + gap
  const fitsAbove = above >= bounds.top + gap
  const top = fitsAbove ? above : below
  // Keep the text-side of nearby rows reachable when the toolbar overlaps a row.
  const left = Math.max(bounds.left + gap, Math.min(anchor.right - toolbarWidth, bounds.right - toolbarWidth - gap))
  if (left + toolbarWidth + gap > bounds.right || top + toolbarHeight + gap > bounds.bottom) return null
  return { left: `${left}px`, top: `${top}px` }
}

export function useSelectionGeometry(source: () => Source, send: (message: Record<string, unknown>) => void) {
  let sequence = 0
  let current: (Source & Observation & { width: number; height: number }) | undefined
  let sample: SelectionGeometry | undefined
  let pending = 0
  const position = shallowRef<ReturnType<typeof toolbarPosition>>(null)
  const anchor = shallowRef<Edges | null>(null)

  function measure() {
    pending = 0
    const { frame, workspace } = source()
    if (frame && current && (current.width !== frame.clientWidth || current.height !== frame.clientHeight)) {
      refresh()
      return
    }
    const root = document.documentElement
    const viewport = { left: 0, top: 0, right: root.clientWidth, bottom: root.clientHeight }
    const bounds = workspace && clientBox(workspace)
    anchor.value = sample?.rect && frame && bounds && getComputedStyle(frame).visibility === 'visible'
      ? translateGeometry(sample.rect, frame.getBoundingClientRect(), frame.clientWidth, bounds, viewport)
      : null
    // The caption scrolls with the sheet. Use the gutter below it when it is visible.
    const caption = workspace?.querySelector('.canvas-meta')?.getBoundingClientRect()
    const visibleWorkspace = bounds && clip({ ...bounds, top: Math.max(bounds.top, caption?.bottom ?? bounds.top) }, viewport)
    position.value = anchor.value && visibleWorkspace ? toolbarPosition(anchor.value, visibleWorkspace) : null
  }

  function schedule() {
    if (!pending && sample) pending = requestAnimationFrame(measure)
  }

  function scrolled(event: Event) {
    if (event.target === window || (current?.frame && event.target instanceof Node && event.target.contains(current.frame))) schedule()
  }

  function clear() {
    cancelAnimationFrame(pending)
    pending = 0
    sample = undefined
    anchor.value = null
    position.value = null
    if (current) {
      window.removeEventListener('scroll', scrolled, true)
      window.removeEventListener('resize', schedule)
    }
    current = undefined
  }

  function refresh() {
    const next = source()
    const previous = current
    const active = next.frame && next.workspace && next.node && next.frame.getClientRects().length > 0 && getComputedStyle(next.frame).visibility === 'visible'
    const width = next.frame?.clientWidth ?? 0
    const height = next.frame?.clientHeight ?? 0
    if (active && previous && next.frame === previous.frame && next.node === previous.node
      && next.version === previous.version && next.viewport === previous.viewport && width === previous.width && height === previous.height) {
      schedule()
      return
    }
    clear()
    if (!active && !previous) return
    const request = ++sequence
    if (active) {
      current = { ...next, request, width, height }
      window.addEventListener('scroll', scrolled, true)
      window.addEventListener('resize', schedule)
    }
    if (next.frame) send({ kind: 'observe-selection', request, node: active ? next.node : null, version: next.version })
  }

  function receive(value: Record<string, unknown>) {
    if (!current) return
    const next = source()
    if (next.node !== current.node || next.version !== current.version || next.viewport !== current.viewport || next.frame !== current.frame) return
    const accepted = readGeometry(value, current)
    // The sandbox viewport can exclude scrollbars. It cannot exceed the frame's layout box.
    // Allow one CSS pixel for the frame and viewport rounding at fractional zoom.
    if (!accepted || !next.frame || accepted.viewport.width > next.frame.clientWidth + 1
      || accepted.viewport.height > next.frame.clientHeight + 1) return
    sample = accepted
    schedule()
  }

  onUnmounted(clear)
  return { anchor: computed(() => anchor.value), position: computed(() => position.value), refresh, clear, receive }
}

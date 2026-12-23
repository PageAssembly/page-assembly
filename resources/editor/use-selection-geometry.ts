import { computed, onUnmounted, shallowRef } from 'vue'
import { clientBox, readGeometry, translateGeometry, type Edges, type Observation, type SelectionGeometry } from './selection-geometry'

type Source = {
  frame: HTMLIFrameElement | null
  workspace: HTMLElement | null
  node: string | null
  version: number
  viewport: string
}

export function useSelectionGeometry(source: () => Source, send: (message: Record<string, unknown>) => void) {
  let sequence = 0
  let current: (Source & Observation) | undefined
  let sample: SelectionGeometry | undefined
  let pending = 0
  const anchor = shallowRef<Edges | null>(null)

  function measure() {
    pending = 0
    const { frame, workspace } = source()
    const root = document.documentElement
    anchor.value = sample?.rect && frame && workspace && getComputedStyle(frame).visibility === 'visible'
      ? translateGeometry(sample.rect, frame.getBoundingClientRect(), frame.clientWidth, clientBox(workspace), { left: 0, top: 0, right: root.clientWidth, bottom: root.clientHeight })
      : null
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
    if (active && previous && next.frame === previous.frame && next.node === previous.node
      && next.version === previous.version && next.viewport === previous.viewport) {
      schedule()
      return
    }
    clear()
    if (!active && !previous) return
    const request = ++sequence
    if (active) {
      current = { ...next, request }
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
  return { anchor: computed(() => anchor.value), refresh, clear, receive }
}

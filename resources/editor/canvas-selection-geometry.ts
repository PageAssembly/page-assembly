import { clientBox, clip, type Edges, type Observation, type SelectionGeometry } from './selection-geometry'

export function observeCanvasSelection(send: (message: SelectionGeometry) => void) {
  let cleanup: (() => void) | undefined
  function stop() {
    cleanup?.()
    cleanup = undefined
  }

  function start(observation: Observation & { node: string }, root: HTMLElement) {
    stop()
    const node = root.querySelector<HTMLElement>(`[data-node="${CSS.escape(observation.node)}"]`)
    const ancestors: HTMLElement[] = []
    for (let parent = node?.parentElement; parent && parent !== document.documentElement; parent = parent.parentElement) {
      ancestors.push(parent)
    }
    let pending = 0
    let previous: string | undefined

    function measure() {
      pending = 0
      const { clientWidth: width, clientHeight: height } = document.documentElement
      let rect = node?.isConnected && node.getClientRects().length && getComputedStyle(node).visibility === 'visible'
        ? clip(node.getBoundingClientRect(), { left: 0, top: 0, right: width, bottom: height }) : null
      for (const ancestor of ancestors) {
        if (!rect) break
        const { overflowX, overflowY } = getComputedStyle(ancestor)
        // The root viewport already accounts for the document scroller.
        if (ancestor === document.body || (overflowX === 'visible' && overflowY === 'visible')) continue
        const bounds: Edges = clientBox(ancestor)
        rect = clip(rect, {
          left: overflowX === 'visible' ? rect.left : bounds.left,
          right: overflowX === 'visible' ? rect.right : bounds.right,
          top: overflowY === 'visible' ? rect.top : bounds.top,
          bottom: overflowY === 'visible' ? rect.bottom : bounds.bottom,
        })
      }
      const signature = JSON.stringify([width, height, rect])
      if (signature === previous) return
      previous = signature
      send({ kind: 'selection-geometry', ...observation, viewport: { width, height }, rect })
    }

    function schedule() {
      if (!pending) pending = requestAnimationFrame(measure)
    }

    function scrolled(event: Event) {
      if (event.target === window || (node && event.target instanceof Node && event.target.contains(node))) schedule()
    }

    const observer = new ResizeObserver(schedule)
    if (node) observer.observe(node, { box: 'border-box' })
    for (const ancestor of ancestors) observer.observe(ancestor, { box: 'border-box' })
    window.addEventListener('resize', schedule)
    window.addEventListener('scroll', scrolled, true)
    cleanup = () => {
      cancelAnimationFrame(pending)
      observer.disconnect()
      window.removeEventListener('resize', schedule)
      window.removeEventListener('scroll', scrolled, true)
    }
    schedule()
    return schedule
  }

  return { start, stop }
}

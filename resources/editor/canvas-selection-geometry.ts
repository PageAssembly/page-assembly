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
    let previous: SelectionGeometry | undefined

    function measure() {
      pending = requestAnimationFrame(measure)
      const { clientWidth: width, clientHeight: height } = document.documentElement
      let rect = node?.isConnected && getComputedStyle(node).visibility === 'visible'
        ? clip(node.getBoundingClientRect(), { left: 0, top: 0, right: width, bottom: height }) : null
      for (const ancestor of ancestors) {
        if (!rect) break
        // The root viewport already accounts for the document scroller.
        if (ancestor === document.body) continue
        const { overflowX, overflowY } = getComputedStyle(ancestor)
        if (overflowX === 'visible' && overflowY === 'visible') continue
        const bounds: Edges = clientBox(ancestor)
        rect = clip(rect, {
          left: overflowX === 'visible' ? rect.left : bounds.left,
          right: overflowX === 'visible' ? rect.right : bounds.right,
          top: overflowY === 'visible' ? rect.top : bounds.top,
          bottom: overflowY === 'visible' ? rect.bottom : bounds.bottom,
        })
      }
      const last = previous?.rect
      if (previous?.viewport.width === width && previous.viewport.height === height
        && (rect === last || (rect && last && rect.left === last.left && rect.top === last.top
          && rect.right === last.right && rect.bottom === last.bottom))) return
      previous = { kind: 'selection-geometry', ...observation, viewport: { width, height }, rect }
      send(previous)
    }

    // Layout and compositor motion can move the selection without resizing any observed box.
    // Sample one selection only, and send a message only when its visible geometry changes.
    pending = requestAnimationFrame(measure)
    cleanup = () => cancelAnimationFrame(pending)
  }

  return { start, stop }
}

import { shallowRef } from 'vue'
import { acceptsChildren, applyLocation, dropLocation, locate, newWidget, normalize, type Source, type Target } from './commands'
import type { useEditor } from './session'
import { contains, scrollSpeed, zone, type Point } from './drag'
import { mark, type FrameAction, type Gesture } from './bridge'
import { registeredWidget } from './widgets'
import { randomUuid } from '../document/uuid'

type Drag = Gesture & { source: Source; point: Point; ending?: number }
export type DragPreview = { type: string; label: string; point: Point }
type Surface = 'canvas' | 'navigator'
type Nodes = { frame: HTMLIFrameElement | null; navigator: HTMLElement | null; inspector: HTMLElement | null; workspace: HTMLElement | null }

export function useDrag(editor: ReturnType<typeof useEditor>, nodes: () => Nodes, send: (msg: Record<string, unknown>) => void) {
  const interacting = shallowRef(false)
  const hint = shallowRef<{ target: Target; surface: Surface }>()
  const preview = shallowRef<DragPreview>()
  let active: Drag | undefined
  let animation = 0
  let sequence = 0
  let probe: { sequence: number; started: number; editing: boolean } | undefined
  let pointer: { id: number; source: Source; start: Point; version: number } | undefined
  let assessment: { signature: string; valid: boolean } | undefined
  let paint: { version: number; started: number } | undefined
  let suppressClick = false

  function clear() {
    cancelAnimationFrame(animation)
    animation = 0
    const id = active?.id
    active = undefined
    pointer = undefined
    interacting.value = false
    assessment = undefined
    probe = undefined
    hint.value = undefined
    preview.value = undefined
    send({ kind: 'hint', id, version: editor.version, sequence, target: null })
  }

  function begin(id: string, version: number, source: Source, point: Point) {
    if (active || !editor.tree || version !== editor.version) return
    const node = source.kind === 'insert' ? newWidget(source.type) : locate(editor.tree.elements, source.id)?.node
    if (!node) return

    const widget = registeredWidget(node)
    const type = node.type
    const content = widget?.canvas === 'button' ? node.props.label : widget?.canvas === 'image' ? node.props.alt : node.props.text
    const label = typeof content === 'string' && content.trim() ? content.trim() : widget?.label ?? type
    preview.value = { type, label, point }
    active = { id, version, source, point }
    interacting.value = true
    assessment = undefined
    tick()
  }

  function down(event: PointerEvent, source: Source) {
    if (event.button !== 0 || !event.isPrimary || active || !editor.tree) return
    suppressClick = false
    const handle = event.currentTarget as HTMLElement
    handle.setPointerCapture(event.pointerId)
    interacting.value = true
    pointer = { id: event.pointerId, source, start: { x: event.clientX, y: event.clientY }, version: editor.version }
  }

  function move(event: PointerEvent) {
    if (pointer?.id !== event.pointerId) return
    const point = { x: event.clientX, y: event.clientY }
    if (!active && Math.hypot(point.x - pointer.start.x, point.y - pointer.start.y) >= 5) {
      begin(randomUuid(), pointer.version, pointer.source, point)
      suppressClick = !!active
    }
    if (active) active.point = point
  }

  function end(event: PointerEvent, cancelled = false) {
    if (pointer?.id !== event.pointerId) return
    pointer = undefined
    if (cancelled) clear()
    else if (active) finish({ x: event.clientX, y: event.clientY })
    else interacting.value = false
  }

  function frameAction(message: FrameAction) {
    const frame = nodes().frame
    if (!frame || message.version !== editor.version) return
    const rect = frame.getBoundingClientRect()
    const scale = rect.width / frame.clientWidth || 1
    const point = { x: rect.left + message.x * scale, y: rect.top + message.y * scale }
    if (message.action === 'start') begin(message.id, message.version, { kind: 'move', id: message.node }, point)
    if (active?.id !== message.id) return
    if (message.action === 'cancel') clear()
    else if (message.action === 'end') finish(point)
    else active.point = point
  }

  function finish(point: Point) {
    if (!active) return
    active.point = point
    active.ending = performance.now()
    preview.value = undefined
    cancelAnimationFrame(animation)
    animation = 0
    probe = undefined
    tick()
  }

  function setHint(target: Target | undefined, surface: Surface) {
    const previous = hint.value
    if (previous?.surface === surface && previous.target.id === target?.id
      && previous.target.side === target?.side && previous.target.axis === target?.axis) return
    if (target === undefined && !previous) return
    hint.value = target ? { target, surface } : undefined
    send({ kind: 'hint', id: active?.id, version: editor.version, sequence, target: surface === 'canvas' ? target : null })
  }

  function resolve(candidate: Target | undefined, surface: Surface, started: number) {
    if (!active || active.version !== editor.version || !editor.tree) return clear()
    const location = candidate && dropLocation(editor.tree, active.source, candidate)
    let valid = false
    if (location) {
      const signature = JSON.stringify(location)
      if (assessment?.signature !== signature) {
        try {
          const draft = structuredClone(editor.tree)
          valid = !!applyLocation(draft, active.source, location)
          if (valid) normalize(draft)
        } catch { valid = false }
        assessment = { signature, valid }
      } else valid = assessment.valid
    }
    setHint(valid ? candidate : undefined, surface)
    mark('drag-feedback', started)
    if (active.ending !== undefined) {
      const { source, ending } = active
      clear()
      if (location && valid && editor.transact(draft => applyLocation(draft, source, location))) {
        paint = { version: editor.version, started: ending }
        mark('drag-commit', ending)
      }
    }
  }

  function canvasTarget(id: string, version: number, received: number, target: Target) {
    if (!active || active.id !== id || active.version !== version || version !== editor.version || probe?.sequence !== received) return
    const { started } = probe
    probe = undefined
    resolve(target, 'canvas', started)
  }

  function tick() {
    if (!active || active.version !== editor.version) return clear()
    const started = performance.now()
    const { point, ending } = active
    if (preview.value && preview.value.point !== point) preview.value = { ...preview.value, point }
    const { frame, navigator, inspector, workspace } = nodes()
    const nav = navigator?.getBoundingClientRect()
    const canvas = frame?.getBoundingClientRect()
    const inspectorRect = inspector?.getBoundingClientRect()
    const workspaceRect = workspace?.getBoundingClientRect()
    if (navigator && nav && contains(nav, point) && getComputedStyle(navigator).visibility === 'visible') {
      probe = undefined
      if (ending === undefined) navigator.scrollBy(0, scrollSpeed(point.y, nav.top, nav.height))
      const hit = document.elementFromPoint(point.x, point.y)
      const row = hit?.closest<HTMLElement>('[data-layer]')
      const id = row?.dataset.layer
      const node = id && editor.tree && locate(editor.tree.elements, id)
      const candidate = row && id
        ? zone(id, row.getBoundingClientRect(), point, 'stack', !!node && acceptsChildren(node.node))
        : hit?.closest('[data-layer-root]') ? { id: null, side: 'inside', axis: 'y' } as const : undefined
      resolve(candidate, 'navigator', started)
    } else if (frame && canvas && contains(canvas, point) && workspaceRect && contains(workspaceRect, point)
      && getComputedStyle(frame).visibility === 'visible') {
      if (workspace && ending === undefined) {
        workspace.scrollBy(scrollSpeed(point.x, workspaceRect.left, workspaceRect.width), 0)
      }
      if (!probe || !probe.editing && started - probe.started > 100) {
        const rect = frame.getBoundingClientRect()
        const scale = rect.width / frame.clientWidth || 1
        probe = { sequence: ++sequence, started, editing: ending !== undefined }
        send({ kind: 'probe', id: active.id, version: active.version, sequence, x: (point.x - rect.left) / scale,
          y: (point.y - rect.top) / scale, scroll: ending === undefined })
      }
      if (ending !== undefined && started - ending > 300) return clear()
    } else {
      probe = undefined
      if (inspector && inspectorRect && contains(inspectorRect, point) && getComputedStyle(inspector).visibility === 'visible' && ending === undefined) {
        inspector.scrollBy(0, scrollSpeed(point.y, inspectorRect.top, inspectorRect.height))
      }
      resolve(undefined, 'navigator', started)
    }
    if (active) animation = requestAnimationFrame(tick)
  }

  function painted(version: number) {
    if (paint?.version === version) {
      mark('drag-paint', paint.started)
      paint = undefined
    }
  }

  function allowClick() {
    const allowed = !suppressClick
    suppressClick = false
    return allowed
  }

  return { hint, preview, interacting, down, move, end, frameAction, canvasTarget, painted, allowClick, clear }
}

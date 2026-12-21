import { createApp, h, nextTick, shallowRef, ref } from 'vue'
import { decodeDocument, type Document } from '../document/document'
import CanvasNode from './CanvasNode.vue'
import { acceptsChildren, locate, type Target } from './commands'
import { gridTarget, scrollSpeed, zone, type Layout, type Point } from './drag'
import { gesture, point, record, target, type Gesture } from './bridge'
import './canvas.css'

const channel = location.hash.slice(1)
const hostOrigin = location.origin
const tree = shallowRef<Document>()
const selection = ref<string | null>(null)
const hint = shallowRef<Target>()
const viewport = ref<'desktop' | 'tablet' | 'mobile'>('desktop')
let version = -1
let lastProbe: (Gesture & { sequence: number }) | undefined
let active: (Gesture & { pointer: number; node: string; start: Point; moved: boolean }) | undefined
let inline: { input: HTMLInputElement | HTMLTextAreaElement; node: string; field: string; version: number } | undefined

function send(message: Record<string, unknown>) {
  window.parent.postMessage({ ...message, channel }, hostOrigin)
}

function probe(position: Point): Target {
  const hit = document.elementFromPoint(position.x, position.y)
  const node = hit?.closest<HTMLElement>('[data-node]')
  const list = hit?.closest<HTMLElement>('[data-list]')
  if (list?.dataset.layout === 'grid' && (!node || node.dataset.node === list.dataset.list)) {
    const items = [...list.children].flatMap(element => element instanceof HTMLElement && element.dataset.node
      ? [{ id: element.dataset.node, rect: element.getBoundingClientRect() }] : [])
    const grid = gridTarget(items, position)
    if (grid) return grid
  }
  if (!node?.dataset.node || !tree.value) return { id: null, side: 'inside', axis: 'y' }
  const entry = locate(tree.value.elements, node.dataset.node)
  const layout = node.parentElement?.dataset.layout as Layout | undefined
  return zone(node.dataset.node, node.getBoundingClientRect(), position, layout ?? 'stack', !!entry && acceptsChildren(entry.node))
}

window.addEventListener('message', async event => {
  const message: unknown = event.data
  if (event.source !== window.parent || event.origin !== hostOrigin || !record(message) || message.channel !== channel) return
  if (message.kind === 'snapshot' && Number.isSafeInteger(message.version) && typeof message.version === 'number'
    && message.version >= version && typeof message.json === 'string'
    && (message.viewport === 'desktop' || message.viewport === 'tablet' || message.viewport === 'mobile')) {
    try {
      if (message.version !== version) {
        tree.value = decodeDocument(message.json)
        if (inline) finishInline(false)
        active = undefined
        lastProbe = undefined
        hint.value = undefined
      }
      version = message.version
      selection.value = typeof message.selection === 'string' ? message.selection : null
      viewport.value = message.viewport
      const applied = version
      await nextTick()
      requestAnimationFrame(() => requestAnimationFrame(() => send({ kind: 'paint', version: applied })))
    } catch { /* Invalid snapshots never replace the canvas. */ }
  }
  if (message.kind === 'probe' && gesture(message) && message.version === version
    && typeof message.sequence === 'number' && Number.isSafeInteger(message.sequence) && point(message)) {
    lastProbe = { id: message.id, version, sequence: message.sequence }
    if (message.scroll === true) window.scrollBy(0, scrollSpeed(message.y, 0, innerHeight))
    send({ kind: 'target', id: message.id, version, sequence: message.sequence, target: probe(message) })
  }
  if (message.kind === 'hint' && message.version === version) {
    if (message.target == null) hint.value = undefined
    else if (gesture(message) && lastProbe?.id === message.id && message.sequence === lastProbe.sequence && target(message.target)) {
      hint.value = message.target
    }
  }
  if (message.kind === 'edit' && message.version === version && typeof message.node === 'string') {
    const nodeId = message.node
    const node = [...document.querySelectorAll<HTMLElement>('[data-node]')].find(item => item.dataset.node === nodeId)
    const field = node?.firstElementChild?.nextElementSibling?.querySelector<HTMLElement>('[data-inline]')
    if (field && field.closest('[data-node]') === node) startInline(field)
  }
})

function startInline(field: HTMLElement) {
  const node = field.closest<HTMLElement>('[data-node]')?.dataset.node
  const name = field.dataset.inline
  if (!node || (name !== 'text' && name !== 'label') || inline) return
  const input = field.tagName === 'P' ? document.createElement('textarea') : document.createElement('input')
  input.value = field.textContent ?? ''
  input.ariaLabel = 'Edit widget text'
  input.className = 'inline-editor'
  field.after(input)
  field.hidden = true
  inline = { input, node, field: name, version }
  input.addEventListener('blur', () => finishInline(true, field), { once: true })
  input.addEventListener('keydown', event => {
    if (!(event instanceof KeyboardEvent)) return
    if (event.key === 'Escape' || event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
      event.preventDefault()
      finishInline(event.key === 'Enter', field)
    }
  })
  input.addEventListener('input', () => send({ kind: 'inline-dirty', dirty: input.value !== field.textContent, version }))
  input.focus()
  input.select()
}

function finishInline(commit: boolean, field = inline?.input.previousElementSibling as HTMLElement | undefined) {
  if (!inline) return
  const edit = inline
  inline = undefined
  edit.input.remove()
  if (field) field.hidden = false
  if (commit && edit.version === version) send({ kind: 'edit', node: edit.node, field: edit.field, text: edit.input.value, version })
  send({ kind: 'inline-dirty', dirty: false, version })
}

document.addEventListener('dblclick', event => {
  const field = (event.target as HTMLElement).closest<HTMLElement>('[data-inline]')
  if (field) startInline(field)
})
document.addEventListener('click', event => {
  const node = (event.target as HTMLElement).closest<HTMLElement>('[data-node]')
  send({ kind: 'select', node: node?.dataset.node ?? null, version })
})
document.addEventListener('pointerdown', event => {
  const grip = (event.target as HTMLElement).closest<HTMLElement>('[data-grip]')
  const node = grip?.closest<HTMLElement>('[data-node]')?.dataset.node
  if (!node || !event.isPrimary || event.button !== 0 || active) return
  grip!.setPointerCapture(event.pointerId)
  active = { id: crypto.randomUUID(), node, pointer: event.pointerId, version, start: { x: event.clientX, y: event.clientY }, moved: false }
})
function sendPointer(event: PointerEvent, action: 'move' | 'end' | 'cancel') {
  if (!active || event.pointerId !== active.pointer) return
  const { id, node, start } = active
  const coords = { x: event.clientX, y: event.clientY }
  if (!active.moved && action === 'move' && Math.hypot(coords.x - start.x, coords.y - start.y) >= 5) {
    active.moved = true
    send({ kind: 'pointer', action: 'start', id, node, version, ...coords })
  }
  if (active.moved) send({ kind: 'pointer', action, id, node, version, ...coords })
  if (action !== 'move') active = undefined
}
document.addEventListener('pointermove', event => sendPointer(event, 'move'))
document.addEventListener('pointerup', event => sendPointer(event, 'end'))
document.addEventListener('pointercancel', event => sendPointer(event, 'cancel'))
document.addEventListener('lostpointercapture', event => sendPointer(event, 'cancel'))
document.addEventListener('keydown', event => {
  if (event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement) return
  const control = event.ctrlKey || event.metaKey
  if (control && ['c', 'v', 'z', 'y', 'd', 's'].includes(event.key.toLowerCase())
    || event.altKey && ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)
    || ['Escape', 'Delete'].includes(event.key)) {
    event.preventDefault()
    send({ kind: 'key', key: event.key, alt: event.altKey, control, shift: event.shiftKey, version })
  }
})

createApp({
  render: () => h('main', { class: 'canvas-page', 'data-root-hint': hint.value?.id === null ? 'true' : undefined },
    tree.value?.elements.length
      ? tree.value.elements.map(node => h(CanvasNode, { key: node.id, node, selection: selection.value, hint: hint.value, viewport: viewport.value }))
      : [h('p', { class: 'canvas-empty' }, 'Add a widget to start your page')]),
}).mount('#pageassembly-canvas')
if (channel && window.parent !== window) send({ kind: 'ready' })

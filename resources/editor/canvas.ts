import { createApp, h, nextTick, shallowRef, ref } from 'vue'
import { decodeDocument, limits, type Document } from '../document/document'
import { compileStyles } from '../document/styles'
import CanvasNode from './CanvasNode.vue'
import { acceptsChildren, locate, type Target } from './commands'
import { gridTarget, scrollSpeed, zone, type Layout, type Point } from './drag'
import { gesture, point, record, target, type Gesture } from './bridge'
import { observation, type Observation } from './selection-geometry'
import { observeCanvasSelection } from './canvas-selection-geometry'
import { isDecorationPreset } from './canvas-decoration'
import './canvas.css'
import { configureWidgets, type WidgetMetadata } from './widgets'
import { randomUuid } from '../document/uuid'

const channel = location.hash.slice(1)
const hostOrigin = location.origin
const tree = shallowRef<Document>()
const selection = ref<string | null>(null)
const hint = shallowRef<Target>()
const mount = document.querySelector<HTMLElement>('#pageassembly-canvas')!
const styleDefaults = JSON.parse(mount.dataset.styleDefaults ?? '{}') as Document['settings']
const stylesheet = document.querySelector<HTMLStyleElement>('#pageassembly-styles')!
function layoutOf(list?: HTMLElement | null): Layout {
  if (!list?.hasAttribute('data-list')) return 'stack'
  const css = getComputedStyle(list)
  if (css.display === 'flex') return 'row'
  const layout = css.getPropertyValue('--pa-layout').trim()
  return layout === 'grid' ? 'grid' : 'stack'
}
let version = -1
let catalogReady = false
let requestedGeometry: Observation | undefined
const geometry = observeCanvasSelection(message => send(message))

window.addEventListener('pagehide', geometry.stop)
window.addEventListener('pageshow', event => {
  const request = requestedGeometry
  if (event.persisted && request?.node && request.node === selection.value && request.version === version) {
    geometry.start({ ...request, node: request.node }, mount)
  }
})
let lastProbe: (Gesture & { sequence: number }) | undefined
let active: (Gesture & { pointer: number; node: string; start: Point; moved: boolean }) | undefined
type Inline = {
  id: string; node: string; name: 'text' | 'label'; base: string; sequence: number;
  input: HTMLTextAreaElement; field?: HTMLElement
}
let inline: Inline | undefined
let projecting = false
let previewHold: { request: string; focused: Inline | undefined } | undefined
const recovery = document.createElement('section')
recovery.className = 'inline-recovery'
recovery.hidden = true
recovery.textContent = 'The widget is unavailable. Undo the change to restore it, or copy your text before pressing Escape.'
document.body.append(recovery)

function send(message: Record<string, unknown>) {
  window.parent.postMessage({ ...message, channel }, hostOrigin)
}

function probe(position: Point): Target {
  const hit = document.elementFromPoint(position.x, position.y)
  const node = hit?.closest<HTMLElement>('[data-node]')
  const list = hit?.closest<HTMLElement>('[data-list]')
  if (list && layoutOf(list) === 'grid' && (!node || node.dataset.node === list.dataset.list)) {
    const items = [...list.children].flatMap(element => element instanceof HTMLElement && element.dataset.node
      ? [{ id: element.dataset.node, rect: element.getBoundingClientRect() }] : [])
    const grid = gridTarget(items, position)
    if (grid) return grid
  }
  if (!node?.dataset.node || !tree.value) return { id: null, side: 'inside', axis: 'y' }
  const entry = locate(tree.value.elements, node.dataset.node)
  const layout = layoutOf(node.parentElement)
  return zone(node.dataset.node, node.getBoundingClientRect(), position, layout, !!entry && acceptsChildren(entry.node))
}

window.addEventListener('message', async event => {
  const message: unknown = event.data
  if (event.source !== window.parent || event.origin !== hostOrigin || !record(message) || message.channel !== channel) return
  if (message.kind === 'widgets' && !catalogReady && Array.isArray(message.catalog)) {
    configureWidgets(message.catalog as WidgetMetadata[])
    catalogReady = true
    return
  }
  if ((message.kind === 'preview-hold' || message.kind === 'preview-release') && Object.keys(message).length === 3
    && typeof message.request === 'string' && message.request.length === 36) {
    if (message.kind === 'preview-hold') {
      if (!inlineComposing) {
        previewHold = { request: message.request, focused: document.activeElement === inline?.input ? inline : undefined }
      }
      send({ kind: 'preview-held', request: message.request, held: !inlineComposing })
    } else if (previewHold?.request === message.request) {
      const { focused } = previewHold
      previewHold = undefined
      if (focused && focused === inline) placeInline(focused, true)
    }
    return
  }
  if (message.kind === 'decoration' && isDecorationPreset(message.preset)) {
    mount.dataset.paDecoration = message.preset
    return
  }
  if (catalogReady && message.kind === 'snapshot' && Number.isSafeInteger(message.version) && typeof message.version === 'number'
    && message.version >= version && typeof message.json === 'string'
    && (message.viewport === 'desktop' || message.viewport === 'tablet' || message.viewport === 'mobile')) {
    try {
      const first = version < 0
      const changed = message.version !== version
      const focused = document.activeElement === inline?.input
      if (changed) {
        const document = decodeDocument(message.json)
        stylesheet.textContent = compileStyles(document, styleDefaults)
        projecting = true
        tree.value = document
        active = undefined
        lastProbe = undefined
        hint.value = undefined
      }
      version = message.version
      selection.value = typeof message.selection === 'string' ? message.selection : null
      const applied = version
      if (requestedGeometry?.version !== version || requestedGeometry.node !== selection.value) geometry.stop()
      await nextTick()
      if (changed && inline) placeInline(inline, focused)
      projecting = false
      if (first) send({ kind: 'initialized' })
      requestAnimationFrame(() => requestAnimationFrame(() => send({ kind: 'paint', version: applied })))
    } catch { /* Invalid snapshots never replace the canvas. */ }
  }
  if (message.kind === 'observe-selection' && observation(message, version)
    && message.request > (requestedGeometry?.request ?? 0)
    && (message.node === null || message.node === selection.value)) {
    const { request, node, version } = message
    requestedGeometry = { request, node, version }
    geometry.stop()
    if (node) geometry.start({ request, node, version }, mount)
    return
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
  if (message.kind === 'flush-inline' && typeof message.request === 'string') {
    send({ kind: 'inline-flush', request: message.request, edit: inlinePayload() })
  }
  if (message.kind === 'inline-result' && inline && message.id === inline.id && typeof message.accepted === 'string') {
    if (message.sequence === inline.sequence) closeInline()
    else {
      inline.base = message.accepted
      sendInlineState()
    }
  }
  if (message.kind === 'edit' && message.version === version && typeof message.node === 'string') {
    const field = inlineField(message.node)
    if (field) startInline(field)
  }
})

function inlineField(nodeId: string): HTMLElement | undefined {
  const node = document.querySelector<HTMLElement>(`[data-node="${CSS.escape(nodeId)}"]`)
  return node?.querySelector<HTMLElement>(':scope > .node-content > [data-inline]') ?? undefined
}

function placeInline(edit: Inline, focus: boolean) {
  const field = inlineField(edit.node)
  const anchor = field?.dataset.inline === edit.name ? field : undefined
  if (edit.field && edit.field !== anchor) edit.field.hidden = false
  edit.field = anchor
  recovery.hidden = !!anchor
  if (anchor) {
    anchor.hidden = true
    if (edit.input.previousElementSibling !== anchor) anchor.after(edit.input)
  } else if (edit.input.parentElement !== recovery) {
    recovery.append(edit.input)
  }
  if (focus && document.activeElement !== edit.input) edit.input.focus({ preventScroll: true })
}

function inlineChanged(edit: Inline): boolean {
  // Textareas normalize CR/CRLF for display. Keep the original value for the host comparison.
  return edit.input.value !== edit.base.replace(/\r\n?/g, '\n')
}

let inlineComposing = false

function sendInlineState() {
  if (inline) send({ kind: 'inline-state', id: inline.id, dirty: inlineChanged(inline), composing: inlineComposing })
}

function inlinePayload() {
  const edit = inline
  if (!edit) return null
  const text = edit.input.value
  if (!inlineChanged(edit)) {
    closeInline()
    return null
  }
  return { id: edit.id, node: edit.node, field: edit.name, base: edit.base, sequence: edit.sequence,
    text: text.length <= limits.bytes ? text : null }
}

function commitInline(save = false) {
  if (save) {
    // All save paths use the same parent-initiated flush, even when focus is here.
    send({ kind: 'save' })
    return
  }
  const edit = inlinePayload()
  if (edit) send({ kind: 'inline-commit', edit })
}

function startInline(field: HTMLElement) {
  const node = field.closest<HTMLElement>('[data-node]')?.dataset.node
  const name = field.dataset.inline
  if (!node || (name !== 'text' && name !== 'label')) return
  if (inline) {
    inline.input.focus()
    return
  }
  const input = document.createElement('textarea')
  input.rows = field.tagName === 'P' ? 2 : 1
  const base = field.textContent ?? ''
  input.value = base
  input.ariaLabel = 'Edit widget text'
  input.className = 'inline-editor'
  const edit: Inline = { id: randomUuid(), input, node, name, base, sequence: 0 }
  inline = edit
  placeInline(edit, true)
  sendInlineState()
  input.addEventListener('blur', () => { if (!projecting && !previewHold && inline === edit) commitInline() })
  input.addEventListener('keydown', event => {
    if (!(event instanceof KeyboardEvent) || event.isComposing) return
    const save = event.key.toLowerCase() === 's' && (event.ctrlKey || event.metaKey)
    if (save || event.key === 'Escape' || event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault()
      if (event.key === 'Escape') closeInline()
      else commitInline(save)
    }
  })
  input.addEventListener('compositionstart', () => { inlineComposing = true; sendInlineState() })
  input.addEventListener('compositionend', () => { inlineComposing = false; sendInlineState() })
  input.addEventListener('input', () => { edit.sequence++; sendInlineState() })
  input.select()
}

function closeInline() {
  if (!inline) return
  const edit = inline
  inline = undefined
  inlineComposing = false
  edit.input.remove()
  if (edit.field) edit.field.hidden = false
  recovery.hidden = true
  send({ kind: 'inline-state', id: edit.id, closed: true })
}

document.addEventListener('dblclick', event => {
  const field = (event.target as HTMLElement).closest<HTMLElement>('[data-inline]')
  if (field) startInline(field)
})
document.addEventListener('click', event => {
  if ((event.target as HTMLElement).closest('a')) event.preventDefault()
  const node = (event.target as HTMLElement).closest<HTMLElement>('[data-node]')
  send({ kind: 'select', node: node?.dataset.node ?? null, version })
})
document.addEventListener('pointerdown', event => {
  const grip = (event.target as HTMLElement).closest<HTMLElement>('[data-grip]')
  const node = grip?.closest<HTMLElement>('[data-node]')?.dataset.node
  if (!node || !event.isPrimary || event.button !== 0 || active) return
  grip!.setPointerCapture(event.pointerId)
  active = { id: randomUuid(), node, pointer: event.pointerId, version, start: { x: event.clientX, y: event.clientY }, moved: false }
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
  if (control && event.key.toLowerCase() === 's') {
    event.preventDefault()
    send({ kind: 'save' })
    return
  }
  if (control && ['c', 'v', 'z', 'y', 'd'].includes(event.key.toLowerCase())
    || event.altKey && ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key)
    || ['Escape', 'Delete'].includes(event.key)) {
    event.preventDefault()
    send({ kind: 'key', key: event.key, alt: event.altKey, control, shift: event.shiftKey, version })
  }
})

createApp({
  render: () => h('main', { class: 'canvas-page', 'data-pa-document': tree.value?.document_id, 'data-root-hint': hint.value?.id === null ? 'true' : undefined },
    tree.value?.elements.length
      ? tree.value.elements.map(node => h(CanvasNode, { key: node.id, node, selection: selection.value, hint: hint.value }))
      : [h('p', { class: 'canvas-empty' }, 'Add a widget to start your page')]),
}).mount('#pageassembly-canvas')
if (channel && window.parent !== window) send({ kind: 'ready' })

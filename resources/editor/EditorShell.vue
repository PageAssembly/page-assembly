<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { acceptsChildren, applyLocation, copyNode, eligibleLocation, keyboardLocation, knownType, locate, rows, widgetTypes, type Source, type WidgetType } from './commands'
import { limits, type Document, type Element, type Json, type StyleState, type Viewport } from '../document/document'
import { createDraftApi, useDraft } from './persistence'
import { useEditor } from './session'
import { gesture, point, record, target } from './bridge'
import { useDrag } from './use-drag'
import DragPreview from './DragPreview.vue'
import EditorIcon from './ui/EditorIcon.vue'
import { randomUuid } from '../document/uuid'
import { breakpoints } from '../document/styles'
import InspectorFields from './controls/InspectorFields.vue'
import type { Metadata, Tab } from './controls/types'

const props = defineProps<{ api: string; canvas: string; csrf: string; documentId: string; controls: Metadata; styleDefaults: Document['settings'] }>()
const editor = useEditor()
const inlineDirty = ref(false)
const inlineError = ref('')
const flushing = ref(false)
const draft = useDraft(createDraftApi(props.api, props.csrf, props.documentId), storeToRefs(editor).tree, editor.load, 1200,
  computed(() => inlineDirty.value || flushing.value))
const { phase, dirty, pending, error, base } = draft
let inlineId: string | undefined
let saveRequest: { id: string; timer: ReturnType<typeof setTimeout>; action: () => void } | undefined
const frame = ref<HTMLIFrameElement | null>(null)
const navigator = ref<HTMLElement | null>(null)
const inspector = ref<HTMLElement | null>(null)
const workspace = ref<HTMLElement | null>(null)
const channel = ref(randomUuid())
const canvasState = ref<'loading' | 'ready' | 'error'>('loading')
let canvasTimer: ReturnType<typeof setTimeout> | undefined
let connected = false
const viewport = ref<Viewport>('desktop')
const zoom = ref<number | 'fit'>('fit')
const workspaceWidth = ref(0)
const width = computed(() => {
  const limits = breakpoints(editor.tree?.settings, props.styleDefaults)
  return viewport.value === 'desktop' ? Math.max(960, limits.tablet + 1) : limits[viewport.value]
})
const scale = computed(() => zoom.value === 'fit'
  ? Math.min(1, (workspaceWidth.value || width.value * .75) / width.value)
  : zoom.value / 100)
const height = ref(640)
const panel = ref<'layers' | 'canvas' | 'inspector'>('canvas')
const context = ref<{ x: number; y: number; node: string }>()
const collapsed = ref(new Set<string>())
const feedback = ref('')
const menu = ref<HTMLElement>()
let menuReturn: HTMLElement | null = null
const layers = computed(() => editor.tree ? rows(editor.tree.elements) : [])
const visibleLayers = computed(() => {
  let hiddenBelow = Infinity
  return layers.value.filter(({ node, depth }) => {
    if (depth > hiddenBelow) return false
    hiddenBelow = collapsed.value.has(node.id) ? depth : Infinity
    return true
  })
})
function layerText(node: Element) {
  const value = node.props.text || node.props.label || node.props.alt
  return typeof value === 'string' ? value.trim() : ''
}
function toggleBranch(id: string) {
  if (collapsed.value.has(id)) collapsed.value.delete(id)
  else collapsed.value.add(id)
}
watch(() => editor.selection, id => {
  if (!id || !editor.tree || !collapsed.value.size) return
  let entry = locate(editor.tree.elements, id)
  while (entry?.parent) {
    collapsed.value.delete(entry.parent)
    entry = locate(editor.tree.elements, entry.parent)
  }
})
const selected = computed(() => editor.selected?.node)
const tabs = computed(() => {
  const node = selected.value
  return node && Object.hasOwn(props.controls, node.type) ? props.controls[node.type][node.widget_version] ?? [] : []
})
const status = computed(() => ({ loading: 'Loading draft…', ready: inlineDirty.value || dirty.value ? 'Unsaved changes' : 'Saved',
  saving: 'Saving…', error: base.value ? 'Save failed' : 'Could not load draft', conflict: 'Draft conflict' })[phase.value])

function send(message: Record<string, unknown>) {
  frame.value?.contentWindow?.postMessage({ ...message, channel: channel.value }, '*')
}

const drag = useDrag(editor, () => ({ frame: frame.value, navigator: navigator.value, inspector: inspector.value, workspace: workspace.value }), send)
const { hint } = drag

function snapshot() {
  if (connected && editor.tree) send({ kind: 'snapshot', version: editor.version, selection: editor.selection, viewport: viewport.value,
    json: JSON.stringify(editor.tree) })
}

function startCanvas() {
  clearTimeout(canvasTimer)
  connected = false
  channel.value = randomUuid()
  canvasState.value = 'loading'
  canvasTimer = setTimeout(() => {
    connected = false
    drag.clear()
    canvasState.value = 'error'
  }, 5000)
}

watch(() => !!editor.tree, present => { if (present) startCanvas() })
watch(() => editor.version, () => drag.clear())
watch([() => editor.version, () => editor.selection, viewport], snapshot, { flush: 'post' })
watch(() => pending.value || inlineDirty.value || flushing.value, waiting => {
  if (waiting) window.addEventListener('beforeunload', warn)
  else window.removeEventListener('beforeunload', warn)
}, { flush: 'sync' })

function requestSave(action: () => void = () => void draft.save()) {
  if (saveRequest || !base.value) return
  if (canvasState.value !== 'ready') {
    action()
    return
  }
  const id = randomUuid()
  flushing.value = true
  const timer = setTimeout(() => {
    saveRequest = undefined
    inlineError.value = 'The canvas did not confirm the text edit. The draft was not saved. Try Save again.'
    flushing.value = false
  }, 3000)
  saveRequest = { id, timer, action }
  send({ kind: 'flush-inline', request: id })
}

function commitInline(value: unknown): boolean {
  if (!record(value) || typeof value.id !== 'string' || value.id !== inlineId
    || typeof value.node !== 'string' || (value.field !== 'text' && value.field !== 'label')
    || typeof value.base !== 'string' || value.base.length > 16384
    || typeof value.sequence !== 'number' || !Number.isSafeInteger(value.sequence)) return false
  const { id, node, field, base: original, sequence, text } = value
  const widget = editor.tree && locate(editor.tree.elements, node)?.node
  const type = widget && knownType(widget)
  const expectedField = type === 'heading' || type === 'text' ? 'text' : type === 'button' ? 'label' : undefined
  const current = widget?.props[field]
  if (typeof text !== 'string' || text.length > limits.bytes) {
    inlineError.value = 'The inline text exceeds the document size limit. Shorten it or press Escape to discard the edit.'
  } else if (field !== expectedField || typeof current !== 'string') {
    inlineError.value = 'The widget is unavailable. Undo the change or copy the inline text before discarding it.'
  } else if (current !== original && current !== text) {
    inlineError.value = 'This field changed during the inline edit. Your text is still in the canvas. Undo the other change or copy your text before pressing Escape.'
  } else {
    if (text !== current && !editor.transact(tree => { locate(tree.elements, node)!.node.props[field] = text })) {
      inlineError.value = `${editor.error} The inline text is still open for correction.`
      editor.error = ''
      return false
    }
    inlineError.value = ''
    send({ kind: 'inline-result', id, sequence, accepted: text })
    return true
  }
  return false
}

function warn(event: BeforeUnloadEvent) {
  event.preventDefault()
  event.returnValue = true
}

function receive(event: MessageEvent<unknown>) {
  const data = event.data
  if (event.source !== frame.value?.contentWindow || event.origin !== 'null' || !record(data) || data.channel !== channel.value) return
  if (data.kind === 'ready' && canvasState.value === 'loading') {
    connected = true
    snapshot()
    return
  }
  if (data.kind === 'initialized' && connected && canvasState.value === 'loading') {
    clearTimeout(canvasTimer)
    canvasState.value = 'ready'
    return
  }
  if (canvasState.value !== 'ready' || !editor.tree) return
  if (data.kind === 'inline-state' && typeof data.id === 'string' && data.id.length <= 64) {
    if (data.closed === true && data.id === inlineId) {
      inlineId = undefined
      inlineDirty.value = false
      inlineError.value = ''
    } else if (typeof data.dirty === 'boolean') {
      inlineId = data.id
      inlineDirty.value = data.dirty
    }
    return
  }
  if (data.kind === 'inline-commit') {
    commitInline(data.edit)
    return
  }
  if (data.kind === 'inline-flush' && saveRequest && data.request === saveRequest.id) {
    const { timer, action } = saveRequest
    clearTimeout(timer)
    saveRequest = undefined
    if (data.edit === null || commitInline(data.edit)) {
      inlineError.value = ''
      action()
    } else if (!inlineError.value) {
      inlineError.value = 'The canvas did not supply the pending text. Try Save again.'
    }
    flushing.value = false
    return
  }
  if (data.kind === 'save') {
    requestSave()
    return
  }
  if (data.version !== editor.version) return
  if (data.kind === 'paint') drag.painted(editor.version)
  if (data.kind === 'select' && (data.node === null || typeof data.node === 'string')) select(data.node)
  if (data.kind === 'target' && gesture(data) && Number.isSafeInteger(data.sequence) && typeof data.sequence === 'number' && target(data.target)) {
    drag.canvasTarget(data.id, data.version, data.sequence, data.target)
  }
  if (data.kind === 'pointer' && gesture(data) && point(data) && typeof data.node === 'string'
    && (data.action === 'start' || data.action === 'move' || data.action === 'end' || data.action === 'cancel')) {
    drag.frameAction({ id: data.id, version: data.version, x: data.x, y: data.y, node: data.node, action: data.action })
  }
  if (data.kind === 'key' && typeof data.key === 'string') shortcut(data.key, data.control === true, data.alt === true, data.shift === true)
}

function select(id: string | null) {
  editor.selection = id && editor.tree && locate(editor.tree.elements, id) ? id : null
  context.value = undefined
}

function changeControl(binding: Tab['binding'], key: string, value: Json | undefined, state: StyleState, coalesce = true) {
  const id = selected.value?.id
  if (!id) return false
  const size = viewport.value
  const coordinate = binding === 'props' ? 'props' : `${size}:${state}`
  editor.transact(tree => {
    const node = locate(tree.elements, id)!.node
    if (binding === 'props') {
      if (value === undefined) delete node.props[key]
      else node.props[key] = value
      return
    }

    if (value !== undefined) {
      const states = (node.styles[size] ??= {})
      const declarations = (states[state] ??= {})
      declarations[key] = value
      return
    }
    const states = node.styles[size]
    const declarations = states?.[state]
    if (!states || !declarations) return
    delete declarations[key]
    if (!Object.keys(declarations).length) delete states[state]
    if (!Object.keys(states).length) delete node.styles[size]
  }, value === undefined || !coalesce ? undefined : `${id}:${coordinate}:${key}`)
  const accepted = editor.error === ''
  if (!accepted) editor.error = ''
  return accepted
}

function add(type: WidgetType) {
  editor.transact(tree => {
    const node = editor.selection && locate(tree.elements, editor.selection)
    const location = node
      ? acceptsChildren(node.node) ? { parent: node.node.id, index: node.node.children.length } : { parent: node.parent, index: node.index + 1 }
      : { parent: null, index: tree.elements.length }
    return applyLocation(tree, { kind: 'insert', type }, location)
  })
}

function remove() {
  editor.transact(tree => {
    const node = editor.selection && locate(tree.elements, editor.selection)
    if (!node) return
    node.list.splice(node.index, 1)
    return node.list[node.index]?.id ?? node.list[node.index - 1]?.id ?? node.parent
  })
}

function duplicate() {
  editor.transact(tree => {
    const node = editor.selection && locate(tree.elements, editor.selection)
    if (!node) return
    const copy = copyNode(node.node)
    node.list.splice(node.index + 1, 0, copy)
    return copy.id
  })
}

function copy() {
  if (selected.value) editor.clipboard = copyNode(selected.value)
}

function paste() {
  const clip = editor.clipboard
  if (!clip) return
  editor.transact(tree => {
    const node = editor.selection && locate(tree.elements, editor.selection)
    const into = node && acceptsChildren(node.node)
    const list = into ? node.node.children : node ? node.list : tree.elements
    const paste = copyNode(clip)
    list.splice(node && !into ? node.index + 1 : list.length, 0, paste)
    return paste.id
  })
}

function canMove(direction: 'up' | 'down' | 'in' | 'out') {
  if (!editor.tree || !editor.selection) return false
  const to = keyboardLocation(editor.tree, editor.selection, direction)
  return !!to && eligibleLocation(editor.tree, { kind: 'move', id: editor.selection }, to)
}

function move(direction: 'up' | 'down' | 'in' | 'out') {
  const id = editor.selection
  if (!id) return
  const result = editor.transact(tree => {
    const to = keyboardLocation(tree, id, direction)
    if (to) return applyLocation(tree, { kind: 'move', id }, to)
  })
  feedback.value = result ? 'Layer moved.' : 'The layer cannot move there.'
}

function openContext(event: MouseEvent, node: Element) {
  select(node.id)
  const trigger = event.currentTarget as HTMLElement
  const rect = trigger.getBoundingClientRect()
  menuReturn = trigger
  context.value = { node: node.id, x: Math.max(8, Math.min(event.clientX || rect.left, innerWidth - 180)), y: Math.max(8, Math.min(event.clientY || rect.bottom, innerHeight - 224)) }
  void nextTick(() => menu.value?.querySelector('button')?.focus())
}

function dismissContext(restore = false, focusSelection = false) {
  const trigger = menuReturn
  menuReturn = null
  context.value = undefined
  if (!restore) return
  void nextTick(() => {
    const activeLayer = navigator.value?.querySelector<HTMLButtonElement>('.layer-label[aria-pressed="true"]')
    if (activeLayer && (focusSelection || !trigger?.isConnected)) activeLayer.focus()
    else if (trigger?.isConnected) trigger.focus()
    else navigator.value?.querySelector<HTMLButtonElement>('.palette button:not(:disabled)')?.focus()
  })
}

function layerAction(action: () => void, focusSelection = false) {
  action()
  dismissContext(true, focusSelection)
}

function tabFromContext(event: KeyboardEvent) {
  const buttons = menu.value?.querySelectorAll<HTMLButtonElement>('button:enabled')
  if (!buttons?.length) return
  const boundary = event.shiftKey ? buttons[0] : buttons[buttons.length - 1]
  if (event.target !== boundary) return
  event.preventDefault()
  dismissContext(true)
}

async function openPalette() {
  panel.value = 'layers'
  await nextTick()
  navigator.value?.querySelector<HTMLButtonElement>('.palette button:not(:disabled)')?.focus()
}

function openInline() {
  if (editor.selection && frame.value && canvasState.value === 'ready') {
    panel.value = 'canvas'
    frame.value.focus()
    send({ kind: 'edit', node: editor.selection, version: editor.version })
  }
}

function shortcut(key: string, control: boolean, alt: boolean, shift: boolean) {
  if (key === 'Escape') { dismissContext(!!context.value); drag.clear(); return true }
  if (key === 'Delete') { remove(); return true }
  if (alt) {
    const directions = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'out', ArrowRight: 'in' } as const
    if (key in directions) { move(directions[key as keyof typeof directions]); return true }
  }
  if (!control) return false
  switch (key.toLowerCase()) {
    case 's': requestSave(); return true
    case 'z': if (shift) editor.redo(); else editor.undo(); return true
    case 'y': editor.redo(); return true
    case 'c': copy(); return !!selected.value
    case 'v': paste(); return !!editor.clipboard
    case 'd': duplicate(); return !!selected.value
    default: return false
  }
}

function keydown(event: KeyboardEvent) {
  if (event.isComposing) return
  if (event.target instanceof HTMLElement && event.target.closest('[data-rich-text-input]')) {
    if ((event.ctrlKey || event.metaKey) && ['s', 'z', 'y'].includes(event.key.toLowerCase())
      && shortcut(event.key, true, false, event.shiftKey)) event.preventDefault()
    return
  }
  if (event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement || event.target instanceof HTMLSelectElement) {
    if (event.key.toLowerCase() === 's' && (event.ctrlKey || event.metaKey)) { event.preventDefault(); requestSave() }
    return
  }
  if (shortcut(event.key, event.ctrlKey || event.metaKey, event.altKey, event.shiftKey)) event.preventDefault()
}

function onLayerClick(id: string) { if (drag.allowClick()) select(id) }
function onWidgetClick(type: WidgetType) { if (drag.allowClick()) add(type) }
function pointerDown(event: PointerEvent, source: Source) { context.value = undefined; drag.down(event, source) }

let observer: ResizeObserver | undefined
onMounted(() => {
  window.addEventListener('message', receive)
  window.addEventListener('keydown', keydown)
  observer = new ResizeObserver(() => {
    const element = workspace.value
    if (!element || !element.clientHeight) return
    const style = getComputedStyle(element)
    workspaceWidth.value = Math.max(1, element.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight))
    height.value = Math.max(320, element.clientHeight - 76)
  })
  if (workspace.value) observer.observe(workspace.value)
  void draft.open()
})
onUnmounted(() => {
  window.removeEventListener('message', receive)
  window.removeEventListener('keydown', keydown)
  window.removeEventListener('beforeunload', warn)
  clearTimeout(canvasTimer)
  clearTimeout(saveRequest?.timer)
  observer?.disconnect()
  drag.clear()
  draft.stop()
})
</script>

<template>
  <div class="editor-shell" :data-panel="panel" @click="dismissContext()"
    @pointermove="drag.move" @pointerup="drag.end($event)" @pointercancel="drag.end($event, true)" @lostpointercapture="drag.end($event, true)">
    <header class="editor-bar">
      <div class="brand"><span class="brand-mark"><EditorIcon name="mark" /></span><div><h1>PageAssembly</h1>
        <span>{{ editor.tree?.settings.title || 'Untitled page' }}</span></div></div>
      <div class="viewport-controls" role="group" aria-label="Viewport">
        <div class="viewport-picker">
        <button v-for="size in (['desktop', 'tablet', 'mobile'] as const)" :key="size" type="button" class="viewport"
          :title="size" :aria-label="size" :aria-pressed="viewport === size" @click="viewport = size">
          <EditorIcon :name="size" /><span>{{ size }}</span>
        </button>
        </div>
        <span class="viewport-width">{{ width }} px</span>
        <label class="zoom-label"><select v-model="zoom" aria-label="Canvas zoom">
          <option value="fit">Fit</option><option v-for="percent in [50, 75, 100, 125]" :key="percent" :value="percent">{{ percent }}%</option>
        </select></label>
      </div>
      <div class="editor-actions">
        <span class="save-status" role="status" :data-phase="phase">
          <EditorIcon v-if="status === 'Saved'" name="check" />{{ status }}
        </span>
        <button type="button" class="pa-icon-button" aria-label="Undo" title="Undo · Ctrl or Command + Z" :disabled="!editor.undoSteps.length" @pointerdown="inlineDirty && $event.preventDefault()" @click="editor.undo()"><EditorIcon name="undo" /></button>
        <button type="button" class="pa-icon-button" aria-label="Redo" title="Redo" :disabled="!editor.redoSteps.length" @pointerdown="inlineDirty && $event.preventDefault()" @click="editor.redo()"><EditorIcon name="redo" /></button>
        <button type="button" class="pa-button-primary" :disabled="!base || flushing || phase === 'saving' || phase === 'conflict' || (!dirty && !inlineDirty && phase !== 'error')" @click="requestSave()">Save</button>
      </div>
    </header>
    <div v-if="phase === 'error' || phase === 'conflict' || inlineError || editor.error" class="notice" role="alert"
      :data-tone="phase === 'conflict' || phase === 'error' ? 'warning' : 'error'">
      <template v-if="phase === 'conflict'">
        <div class="notice-message"><EditorIcon name="warning" /><div><strong>Another editor saved a newer draft.</strong>
          <p>Using the server draft discards your unsaved changes.</p></div></div>
        <div class="notice-actions"><button type="button" @click="draft.useServer()">Use server draft</button>
          <button type="button" class="pa-button-primary" @click="requestSave(draft.keepLocal)">Keep and save my draft</button></div>
      </template>
      <template v-else-if="phase === 'error'">
        <div class="notice-message"><EditorIcon name="warning" /><div><strong>{{ status }}.</strong><p>{{ error }}</p></div></div>
        <button type="button" @click="base ? requestSave() : draft.open()">{{ base ? 'Retry save' : 'Retry loading' }}</button>
      </template>
      <template v-else><span class="notice-message"><EditorIcon name="warning" />{{ inlineError || editor.error }}</span></template>
      <p v-if="inlineError && (phase === 'error' || phase === 'conflict')">{{ inlineError }}</p>
    </div>
    <nav class="panel-tabs" aria-label="Editor panels">
      <button v-for="tab in (['layers', 'canvas', 'inspector'] as const)" :key="tab" type="button" :aria-pressed="panel === tab" @click="panel = tab"><EditorIcon :name="tab === 'canvas' ? 'desktop' : tab" />{{ tab }}</button>
    </nav>
    <aside ref="navigator" class="panel navigator" aria-label="Widgets and layers">
      <section>
        <h2><EditorIcon name="plus" />Add widget</h2>
        <p class="palette-scope">{{ selected && acceptsChildren(selected) ? 'Inside selected container' : selected ? 'After selected layer' : 'At page level' }}</p>
        <div class="palette">
          <button v-for="type in widgetTypes" :key="type" type="button" :disabled="!editor.tree"
            @pointerdown="pointerDown($event, { kind: 'insert', type })" @click="onWidgetClick(type)">
            <EditorIcon :name="type" /><span>{{ type }}</span>
          </button>
        </div>
      </section>
      <section class="layers-section">
        <h2><EditorIcon name="layers" />Layers <span>{{ layers.length }}</span></h2>
        <div class="layers" data-layer-root :data-edge="hint?.surface === 'navigator' && hint.target.id === null ? 'inside' : undefined">
          <p v-if="!layers.length" class="side-note">{{ editor.tree ? 'Add a widget to start your layout.' : 'Waiting for the draft.' }}</p>
          <div v-for="{ node, depth } in visibleLayers" :key="node.id" class="layer" :data-layer="node.id"
            :data-edge="hint?.surface === 'navigator' && hint.target.id === node.id ? hint.target.side : undefined"
            :style="{ '--depth': Math.min(depth - 1, 12) }">
            <button v-if="node.children.length" type="button" class="layer-disclosure pa-icon-button"
              :aria-label="`${collapsed.has(node.id) ? 'Expand' : 'Collapse'} ${node.type} layers`"
              :aria-expanded="!collapsed.has(node.id)" @click="toggleBranch(node.id)"><EditorIcon name="chevron" /></button>
            <span v-else class="layer-disclosure-spacer" aria-hidden="true"></span>
            <button type="button" class="layer-label" :aria-pressed="editor.selection === node.id"
              @pointerdown="pointerDown($event, { kind: 'move', id: node.id })" @click="onLayerClick(node.id)"
              @contextmenu.prevent="openContext($event, node)">
              <EditorIcon :name="knownType(node) ?? 'container'" />
              <span><strong>{{ knownType(node) ?? node.type }}</strong><small v-if="layerText(node)">{{ layerText(node) }}</small></span>
            </button>
            <button type="button" class="layer-menu pa-icon-button" :title="`Actions for ${node.type}`"
              :aria-label="`Actions for ${node.type}${layerText(node) ? ': ' + layerText(node).slice(0, 80) : ''}`"
              :aria-expanded="context?.node === node.id" @click.stop="openContext($event, node)"><EditorIcon name="more" /></button>
          </div>
        </div>
      </section>
    </aside>
    <main ref="workspace" class="workspace" aria-label="Canvas workspace">
      <div v-if="editor.tree" class="canvas-meta">
        <span><EditorIcon :name="viewport" />{{ viewport }}</span>
        <button v-if="!layers.length" class="canvas-add" type="button" @click="openPalette"><EditorIcon name="plus" />Add widget</button>
        <span>{{ width }} px · {{ Math.round(scale * 100) }}%</span>
      </div>
      <div v-if="editor.tree" class="sheet" :style="{ width: `${width * scale}px`, height: `${height}px` }">
        <div v-if="canvasState === 'error'" class="canvas-state" role="alert">
          <strong>The canvas did not load.</strong>
          <p>Your document is still available in Layers and Inspector.</p>
          <button type="button" @click="startCanvas()">Retry canvas</button>
        </div>
        <div v-if="canvasState === 'loading'" class="canvas-state" aria-busy="true">Loading canvas…</div>
        <iframe v-if="canvasState !== 'error'" :key="channel" ref="frame" title="Page canvas" sandbox="allow-scripts" referrerpolicy="no-referrer" :class="{ 'canvas-starting': canvasState === 'loading' }" :src="`${canvas}#${channel}`"
          :style="{ width: `${width}px`, height: `${height / scale}px`, transform: `scale(${scale})` }"></iframe>
      </div>
      <div v-else-if="phase === 'loading'" class="loading" aria-label="Loading draft" aria-busy="true"><span></span><span></span><span></span></div>
      <div v-else class="workspace-empty"><EditorIcon name="warning" /><strong>Draft unavailable</strong><p>Retry loading from the message above.</p></div>
    </main>
    <aside ref="inspector" class="panel inspector" aria-label="Inspector">
      <div class="inspector-header"><EditorIcon name="inspector" /><h2>Inspector</h2></div>
      <section class="widget-settings">
        <template v-if="selected">
          <InspectorFields v-if="tabs.length && editor.tree" :node="selected" :tabs="tabs" :viewport="viewport"
            :settings="editor.tree.settings" :style-defaults="styleDefaults" :canvas-ready="canvasState === 'ready'" :change="changeControl" @inline="openInline">
            <template #selection>
              <div class="selection-heading">
                <EditorIcon :name="knownType(selected) ?? 'layers'" />
                <div><h2 class="widget-type">{{ knownType(selected) ?? selected.type }}</h2>
                  <p v-if="layerText(selected)">{{ layerText(selected) }}</p></div>
              </div>
            </template>
          </InspectorFields>
          <p v-else class="side-note">This widget version can be moved or copied. Its content is preserved.</p>
          <div class="inspector-actions" role="group" aria-label="Move selected layer">
            <button type="button" :disabled="!canMove('up')" title="Alt + Up" @click="move('up')">Up</button>
            <button type="button" :disabled="!canMove('down')" title="Alt + Down" @click="move('down')">Down</button>
            <button type="button" :disabled="!canMove('out')" title="Alt + Left" @click="move('out')">Outdent</button>
            <button type="button" :disabled="!canMove('in')" title="Alt + Right" @click="move('in')">Indent</button>
          </div>
          <div class="inspector-actions" role="group" aria-label="Edit selected layer">
            <button type="button" @click="duplicate()">Duplicate</button><button type="button" @click="copy()">Copy</button>
            <button type="button" :disabled="!editor.clipboard" @click="paste()">Paste</button><button type="button" class="pa-button-danger" @click="remove()">Delete</button>
          </div>
        </template>
        <div v-else class="selection-heading"><EditorIcon name="layers" /><h2>Select a widget</h2></div>
      </section>
      <section class="page-settings"><h2>Page settings</h2>
        <label>Title <input :value="editor.tree?.settings.title || ''" :disabled="!editor.tree" maxlength="255"
          @input="editor.transact(tree => { tree.settings.title = ($event.target as HTMLInputElement).value }, 'page:title')"></label>
      </section>
    </aside>
    <div class="sr-only" aria-live="polite">{{ feedback }}</div>
    <DragPreview :state="drag.preview" :target="hint?.target" />
    <div v-if="context" ref="menu" class="context" role="group" aria-label="Layer actions"
      :style="{ left: `${context.x}px`, top: `${context.y}px` }" @click.stop @keydown.tab="tabFromContext">
      <button type="button" @click="layerAction(duplicate, true)">Duplicate</button>
      <button type="button" @click="layerAction(copy)">Copy</button>
      <button type="button" :disabled="!editor.clipboard" @click="layerAction(paste, true)">Paste</button>
      <button type="button" class="pa-button-danger" @click="layerAction(remove, true)">Delete</button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { acceptsChildren, applyLocation, copyNode, eligibleLocation, keyboardLocation, knownType, locate, rows, widgetTypes, type Source, type WidgetType } from './commands'
import type { Element } from '../document/document'
import { createDraftApi, useDraft } from './persistence'
import { useEditor } from './session'
import { gesture, point, record, target } from './bridge'
import { useDrag } from './use-drag'

const props = defineProps<{ api: string; canvas: string; csrf: string; documentId: string }>()
const editor = useEditor()
const draft = useDraft(createDraftApi(props.api, props.csrf, props.documentId), storeToRefs(editor).tree, editor.load)
const { phase, dirty, pending, error, base } = draft
const inlineDirty = ref(false)
const frame = ref<HTMLIFrameElement | null>(null)
const navigator = ref<HTMLElement | null>(null)
const inspector = ref<HTMLElement | null>(null)
const workspace = ref<HTMLElement | null>(null)
const channel = crypto.randomUUID()
const ready = ref(false)
const viewport = ref<'desktop' | 'tablet' | 'mobile'>('desktop')
const zoom = ref(75)
const width = computed(() => ({ desktop: 960, tablet: 768, mobile: 390 })[viewport.value])
const height = ref(640)
const panel = ref<'layers' | 'canvas' | 'inspector'>('canvas')
const context = ref<{ x: number; y: number }>()
const menu = ref<HTMLElement>()
let menuReturn: HTMLElement | null = null
const layers = computed(() => editor.tree ? rows(editor.tree.elements) : [])
const selected = computed(() => editor.selected?.node)
const selectionType = computed(() => selected.value ? knownType(selected.value) : undefined)
const contentField = computed(() => selectionType.value === 'button' ? 'label'
  : selectionType.value === 'image' ? 'alt' : selectionType.value === 'heading' || selectionType.value === 'text' ? 'text' : undefined)
const status = computed(() => ({ loading: 'Loading draft…', ready: dirty.value ? 'Unsaved changes' : 'Saved',
  saving: 'Saving…', error: base.value ? 'Save failed' : 'Could not load draft', conflict: 'Draft conflict' })[phase.value])

function send(message: Record<string, unknown>) {
  frame.value?.contentWindow?.postMessage({ ...message, channel }, '*')
}

const drag = useDrag(editor, () => ({ frame: frame.value, navigator: navigator.value, inspector: inspector.value, workspace: workspace.value }), send)
const { hint } = drag

function snapshot() {
  if (ready.value && editor.tree) send({ kind: 'snapshot', version: editor.version, selection: editor.selection, viewport: viewport.value,
    json: JSON.stringify(editor.tree) })
}

watch(() => editor.version, () => { inlineDirty.value = false; drag.clear() })
watch([() => editor.version, () => editor.selection, viewport, ready], snapshot, { flush: 'post' })
watch(() => pending.value || inlineDirty.value, waiting => {
  if (waiting) window.addEventListener('beforeunload', warn)
  else window.removeEventListener('beforeunload', warn)
}, { flush: 'sync' })

function warn(event: BeforeUnloadEvent) {
  event.preventDefault()
  event.returnValue = true
}

function receive(event: MessageEvent<unknown>) {
  const data = event.data
  if (event.source !== frame.value?.contentWindow || event.origin !== 'null' || !record(data) || data.channel !== channel) return
  if (data.kind === 'ready') {
    ready.value = true
    snapshot()
  }
  if (data.version !== editor.version || !editor.tree) return
  if (data.kind === 'inline-dirty') inlineDirty.value = data.dirty === true
  if (data.kind === 'paint') drag.painted(editor.version)
  if (data.kind === 'select' && (data.node === null || typeof data.node === 'string')) select(data.node)
  if (data.kind === 'edit' && typeof data.node === 'string' && typeof data.text === 'string' && (data.field === 'text' || data.field === 'label')) {
    if (data.text.length <= 16384) changeProp(data.node, data.field, data.text)
  }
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

function changeProp(id: string, field: string, value: string | number) {
  editor.transact(tree => {
    const node = locate(tree.elements, id)?.node
    const type = node && knownType(node)
    if (!node || !type) return
    const allowed = { container: ['layout'], heading: ['text', 'level'], text: ['text'], image: ['alt'], button: ['label'] }
    if (!allowed[type].includes(field)) return
    node.props[field] = value
  }, `${id}:${field}`)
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
  editor.transact(tree => {
    const to = keyboardLocation(tree, id, direction)
    if (to) return applyLocation(tree, { kind: 'move', id }, to)
  })
}

function openContext(event: MouseEvent, node: Element) {
  select(node.id)
  const trigger = event.currentTarget as HTMLElement
  const rect = trigger.getBoundingClientRect()
  menuReturn = trigger
  context.value = { x: Math.max(8, Math.min(event.clientX || rect.left, innerWidth - 180)), y: Math.max(8, Math.min(event.clientY || rect.bottom, innerHeight - 224)) }
  void nextTick(() => menu.value?.querySelector('button')?.focus())
}

function openInline() {
  if (editor.selection && contentField.value && contentField.value !== 'alt' && frame.value) {
    panel.value = 'canvas'
    frame.value.focus()
    send({ kind: 'edit', node: editor.selection, version: editor.version })
  }
}

function shortcut(key: string, control: boolean, alt: boolean, shift: boolean) {
  if (key === 'Escape') { if (context.value) menuReturn?.focus(); context.value = undefined; drag.clear(); return true }
  if (key === 'Delete') { remove(); return true }
  if (alt) {
    const directions = { ArrowUp: 'up', ArrowDown: 'down', ArrowLeft: 'out', ArrowRight: 'in' } as const
    if (key in directions) { move(directions[key as keyof typeof directions]); return true }
  }
  if (!control) return false
  switch (key.toLowerCase()) {
    case 's': void draft.save(); return true
    case 'z': if (shift) editor.redo(); else editor.undo(); return true
    case 'y': editor.redo(); return true
    case 'c': copy(); return !!selected.value
    case 'v': paste(); return !!editor.clipboard
    case 'd': duplicate(); return !!selected.value
    default: return false
  }
}

function keydown(event: KeyboardEvent) {
  if (event.isComposing || event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement || event.target instanceof HTMLSelectElement) {
    if (event.key.toLowerCase() === 's' && (event.ctrlKey || event.metaKey)) { event.preventDefault(); void draft.save() }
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
    if (workspace.value && workspace.value.clientHeight > 0) height.value = Math.max(320, workspace.value.clientHeight - 48)
  })
  if (workspace.value) observer.observe(workspace.value)
  void draft.open()
})
onUnmounted(() => {
  window.removeEventListener('message', receive)
  window.removeEventListener('keydown', keydown)
  window.removeEventListener('beforeunload', warn)
  observer?.disconnect()
  drag.clear()
  draft.stop()
})
</script>

<template>
  <div class="editor-shell" :data-panel="panel" @click="context = undefined"
    @pointermove="drag.move" @pointerup="drag.end($event)" @pointercancel="drag.end($event, true)" @lostpointercapture="drag.end($event, true)">
    <header class="editor-bar">
      <div class="brand"><span class="brand-mark" aria-hidden="true"></span><div><h1>PageAssembly</h1>
        <span>{{ editor.tree?.settings.title || 'Untitled page' }}</span></div></div>
      <div class="viewport-controls" role="group" aria-label="Viewport">
        <button v-for="size in (['desktop', 'tablet', 'mobile'] as const)" :key="size" type="button" class="viewport"
          :aria-pressed="viewport === size" @click="viewport = size">{{ size }}</button>
        <label class="zoom-label">Zoom <select v-model.number="zoom" aria-label="Canvas zoom"><option v-for="scale in [50, 75, 100, 125]" :key="scale" :value="scale">{{ scale }}%</option></select></label>
      </div>
      <div class="editor-actions">
        <span class="save-status" role="status" :data-phase="phase">{{ status }}</span>
        <button type="button" title="Ctrl or Command + Z" :disabled="!editor.undoSteps.length" @click="editor.undo()">Undo</button>
        <button type="button" :disabled="!editor.redoSteps.length" @click="editor.redo()">Redo</button>
        <button type="button" class="primary" :disabled="!base || phase === 'saving' || phase === 'conflict' || (!dirty && phase !== 'error')" @click="draft.save()">Save</button>
      </div>
    </header>
    <div v-if="phase === 'error' || phase === 'conflict' || editor.error" class="notice" role="alert">
      <template v-if="phase === 'conflict'">
        <div><strong>Another editor saved a newer draft.</strong> Choose which draft to keep.</div>
        <div class="notice-actions"><button type="button" @click="draft.useServer()">Use server draft</button>
          <button type="button" class="primary" @click="draft.keepLocal()">Keep and save my draft</button></div>
      </template>
      <template v-else-if="phase === 'error'">
        <div><strong>{{ status }}.</strong> {{ error }}</div>
        <button type="button" @click="base ? draft.save() : draft.open()">{{ base ? 'Retry save' : 'Retry loading' }}</button>
      </template>
      <template v-else>{{ editor.error }}</template>
    </div>
    <nav class="panel-tabs" aria-label="Editor panels">
      <button v-for="tab in (['layers', 'canvas', 'inspector'] as const)" :key="tab" type="button" :aria-pressed="panel === tab" @click="panel = tab">{{ tab }}</button>
    </nav>
    <aside ref="navigator" class="panel navigator" aria-label="Widgets and layers">
      <section>
        <h2>Widgets</h2>
        <div class="palette">
          <button v-for="type in widgetTypes" :key="type" type="button" :disabled="!editor.tree"
            @pointerdown="pointerDown($event, { kind: 'insert', type })" @click="onWidgetClick(type)">
            {{ type }}
          </button>
        </div>
      </section>
      <section class="layers-section">
        <h2>Layers <span>{{ layers.length }}</span></h2>
        <div class="layers" data-layer-root :data-edge="hint?.surface === 'navigator' && hint.target.id === null ? 'inside' : undefined">
          <p v-if="!layers.length" class="side-note">{{ editor.tree ? 'Add a widget to start your layout.' : 'Waiting for the draft.' }}</p>
          <div v-for="{ node, depth } in layers" :key="node.id" class="layer" :data-layer="node.id"
            :data-edge="hint?.surface === 'navigator' && hint.target.id === node.id ? hint.target.side : undefined"
            :style="{ '--depth': Math.min(depth - 1, 12) }">
            <button type="button" class="layer-label" :aria-pressed="editor.selection === node.id"
              @pointerdown="pointerDown($event, { kind: 'move', id: node.id })" @click="onLayerClick(node.id)"
              @contextmenu.prevent="openContext($event, node)">{{ knownType(node) ?? node.type }}</button>
            <button type="button" class="layer-menu" :aria-label="`Actions for ${node.type}`" @click.stop="openContext($event, node)"><span aria-hidden="true"></span></button>
          </div>
        </div>
      </section>
    </aside>
    <main ref="workspace" class="workspace" aria-label="Canvas workspace">
      <div v-if="editor.tree" class="sheet" :style="{ width: `${width * zoom / 100}px`, height: `${height}px` }">
        <iframe ref="frame" title="Page canvas" sandbox="allow-scripts" referrerpolicy="no-referrer" :src="`${canvas}#${channel}`"
          :style="{ width: `${width}px`, height: `${height * 100 / zoom}px`, transform: `scale(${zoom / 100})` }"></iframe>
      </div>
      <div v-else-if="phase === 'loading'" class="loading" aria-label="Loading draft" aria-busy="true"><span></span><span></span><span></span></div>
    </main>
    <aside ref="inspector" class="panel inspector" aria-label="Inspector">
      <section><h2>Page</h2>
        <label>Title <input :value="editor.tree?.settings.title || ''" :disabled="!editor.tree" maxlength="255"
          @input="editor.transact(tree => { tree.settings.title = ($event.target as HTMLInputElement).value }, 'page:title')"></label>
      </section>
      <section class="widget-settings">
        <h2>{{ selected ? (knownType(selected) ?? selected.type) : 'Widget' }}</h2>
        <template v-if="selected">
          <label v-if="selectionType === 'container'">Layout <select :value="selected.props.layout" @change="changeProp(selected.id, 'layout', ($event.target as HTMLSelectElement).value)">
            <option value="stack">Vertical</option><option value="row">Horizontal</option><option value="grid">Grid</option>
          </select></label>
          <label v-if="selectionType === 'heading'">Heading level <select :value="selected.props.level" @change="changeProp(selected.id, 'level', Number(($event.target as HTMLSelectElement).value))">
            <option v-for="level in 6" :key="level" :value="level">H{{ level }}</option>
          </select></label>
          <label v-if="contentField">{{ contentField === 'alt' ? 'Alternative text' : 'Text' }}
            <textarea :value="String(selected.props[contentField] ?? '')" :maxlength="contentField === 'text' ? 8192 : 512"
              @input="changeProp(selected.id, contentField, ($event.target as HTMLTextAreaElement).value)"></textarea>
          </label>
          <button v-if="contentField && contentField !== 'alt'" type="button" @click="openInline()">Edit on canvas</button>
          <p v-if="!selectionType" class="side-note">This widget version can be moved or copied. Its content is preserved.</p>
          <div class="inspector-actions" role="group" aria-label="Move selected layer">
            <button type="button" :disabled="!canMove('up')" title="Alt + Up" @click="move('up')">Up</button>
            <button type="button" :disabled="!canMove('down')" title="Alt + Down" @click="move('down')">Down</button>
            <button type="button" :disabled="!canMove('out')" title="Alt + Left" @click="move('out')">Outdent</button>
            <button type="button" :disabled="!canMove('in')" title="Alt + Right" @click="move('in')">Indent</button>
          </div>
          <div class="inspector-actions" role="group" aria-label="Edit selected layer">
            <button type="button" @click="duplicate()">Duplicate</button><button type="button" @click="copy()">Copy</button>
            <button type="button" :disabled="!editor.clipboard" @click="paste()">Paste</button><button type="button" class="danger" @click="remove()">Delete</button>
          </div>
        </template>
        <p v-else class="side-note">Select a widget on the canvas or in Layers.</p>
      </section>
    </aside>
    <div v-if="context" ref="menu" class="context" role="group" aria-label="Layer actions" :style="{ left: `${context.x || 16}px`, top: `${context.y || 100}px` }">
      <button type="button" @click="duplicate()">Duplicate</button><button type="button" @click="copy()">Copy</button>
      <button type="button" :disabled="!editor.clipboard" @click="paste()">Paste</button><button type="button" class="danger" @click="remove()">Delete</button>
    </div>
  </div>
</template>

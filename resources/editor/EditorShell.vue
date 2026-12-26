<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { acceptsChildren, applyLocation, copyNode, eligibleLocation, keyboardLocation, locate, rows, type MoveDirection, type Source, type WidgetType } from './commands'
import { limits, type Document, type Element, type Json, type StyleState, type Viewport } from '../document/document'
import { createDraftApi, useDraft } from './persistence'
import { useEditor } from './session'
import { gesture, point, record, target } from './bridge'
import { useDrag } from './use-drag'
import { useSelectionGeometry } from './use-selection-geometry'
import DragPreview from './DragPreview.vue'
import EditorIcon from './ui/EditorIcon.vue'
import { randomUuid } from '../document/uuid'
import { breakpoints } from '../document/styles'
import type { ColorScheme, EditorAppearance, ThemeId } from './appearance'
import EditorAppearanceControl from './regions/EditorAppearanceControl.vue'
import ZoomControl from './regions/ZoomControl.vue'
import DocumentActions from './regions/DocumentActions.vue'
import DraftPreview from './regions/DraftPreview.vue'
import EditorInspector from './regions/EditorInspector.vue'
import EditorLayers from './regions/EditorLayers.vue'
import ViewportControls from './regions/ViewportControls.vue'
import WidgetPalette from './regions/WidgetPalette.vue'
import type { Tab } from './controls/types'
import { registeredWidget, type WidgetMetadata } from './widgets'

const props = defineProps<{ api: string; canvas: string; preview: string; csrf: string; documentId: string; widgets: WidgetMetadata[]; styleDefaults: Document['settings']; appearance: EditorAppearance }>()
const editor = useEditor()
const { appearance } = props
const { theme, scheme, layout, themeOverride, schemeOverride } = appearance
const inspectorVisible = ref(true)
const hostComposing = ref(false)
const canvasComposing = ref(false)
const inlineDirty = ref(false)
const inlineError = ref('')
const flushing = ref(false)
const previewSession = shallowRef<{ id: string; focus: HTMLElement; canvas: boolean }>()
const previewOpen = ref(false)
const previewError = ref('')
let previewTimer: ReturnType<typeof setTimeout> | undefined
const draft = useDraft(createDraftApi(props.api, props.csrf, props.documentId), storeToRefs(editor).tree, editor.load, 1200,
  computed(() => inlineDirty.value || flushing.value || !!previewSession.value))
const { phase, dirty, pending, error, base } = draft
const inlineId = ref<string>()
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
type Tray = 'layers' | 'insert'
const focusDock = computed(() => layout.value.navigator === 'trays')
const contextStage = computed(() => layout.value.navigator === 'raised')
const tray = ref<Tray | null>(null)
const inspectorToggle = ref<HTMLButtonElement>()
const shell = ref<HTMLElement>()
let trayReturn: HTMLElement | null = null
let panelBeforeTray: 'canvas' | 'inspector' = 'canvas'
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
  return (node && registeredWidget(node)?.controls) || []
})
const canSave = computed(() => !!base.value && !flushing.value && phase.value !== 'saving' && phase.value !== 'conflict'
  && (dirty.value || inlineDirty.value || phase.value === 'error'))
const status = computed(() => ({ loading: 'Loading draft…', ready: inlineDirty.value || dirty.value ? 'Unsaved changes' : 'Saved',
  saving: 'Saving…', error: base.value ? 'Save failed' : 'Could not load draft', conflict: 'Draft conflict' })[phase.value])

function send(message: Record<string, unknown>) {
  frame.value?.contentWindow?.postMessage({ ...message, channel: channel.value }, '*')
}

const drag = useDrag(editor, () => ({
  frame: frame.value,
  navigator: layout.value.navigator === 'layers-first'
    ? navigator.value?.querySelector<HTMLElement>('.layers-section') ?? null
    : navigator.value,
  inspector: inspector.value,
  workspace: workspace.value,
}), send)
const { hint } = drag
const appearanceBusy = computed(() => drag.interacting.value || hostComposing.value || canvasComposing.value)
const canPreview = computed(() => !!base.value && !flushing.value && !appearanceBusy.value && !previewSession.value)
const queuedTheme = shallowRef<ThemeId | null>()
const queuedScheme = shallowRef<ColorScheme | null>()
const navigatorOrder = computed(() => layout.value.navigator === 'layers-first' || contextStage.value
  ? ['layers', 'palette'] as const
  : ['palette', 'layers'] as const)

function setAppearanceTheme(id: ThemeId | null) {
  if (appearanceBusy.value) queuedTheme.value = id
  else {
    queuedTheme.value = undefined
    appearance.setTheme(id)
  }
}

function setAppearanceScheme(mode: ColorScheme | null) {
  if (appearanceBusy.value) queuedScheme.value = mode
  else {
    queuedScheme.value = undefined
    appearance.setScheme(mode)
  }
}

watch(appearanceBusy, busy => {
  if (busy) return
  if (queuedTheme.value !== undefined) appearance.setTheme(queuedTheme.value)
  if (queuedScheme.value !== undefined) appearance.setScheme(queuedScheme.value)
  queuedTheme.value = queuedScheme.value = undefined
})

function preserveEditFocus() {
  const active = document.activeElement
  return active === frame.value || !!active?.closest('[data-rich-text-input], input, textarea, [contenteditable="true"]')
}

function openPreview(event: MouseEvent) {
  if (!canPreview.value || !(event.currentTarget instanceof HTMLElement)) return
  previewError.value = ''
  const active = document.activeElement
  const focus = preserveEditFocus() && active instanceof HTMLElement ? active : event.currentTarget
  const session = { id: randomUuid(), focus, canvas: focus === frame.value && canvasState.value === 'ready' }
  previewSession.value = session
  if (session.canvas) {
    // Hold blur commits before the modal takes focus from the inline editor.
    send({ kind: 'preview-hold', request: session.id })
    previewTimer = setTimeout(() => {
      previewError.value = 'The canvas did not confirm the preview. Try Preview again.'
      void closePreview()
    }, 3000)
  } else {
    previewOpen.value = true
  }
}

async function closePreview() {
  const session = previewSession.value
  if (!session) return
  clearTimeout(previewTimer)
  previewOpen.value = false
  previewSession.value = undefined
  await nextTick()
  session.focus.focus({ preventScroll: true })
  if (session.canvas) send({ kind: 'preview-release', request: session.id })
}

let projected: { version: number; selection: string | null; viewport: Viewport } | undefined
function snapshot() {
  if (!connected || !editor.tree) return
  projected = { version: editor.version, selection: editor.selection, viewport: viewport.value }
  send({ kind: 'snapshot', ...projected, json: JSON.stringify(editor.tree) })
  // Observation requests must follow the matching snapshot on the message channel.
  geometry.refresh()
}

function sendDecoration() {
  if (connected) send({ kind: 'decoration', preset: theme.value })
}
watch(theme, sendDecoration)

function startCanvas() {
  clearTimeout(canvasTimer)
  geometry.clear()
  projected = undefined
  connected = false
  channel.value = randomUuid()
  canvasState.value = 'loading'
  canvasComposing.value = false
  inlineId.value = undefined
  canvasTimer = setTimeout(() => {
    connected = false
    drag.clear()
    canvasState.value = 'error'
  }, 5000)
}

watch(() => !!editor.tree, present => { if (present) startCanvas() })
watch(() => editor.version, () => drag.clear())
watch([() => editor.version, () => editor.selection, viewport], snapshot, { flush: 'post' })

const geometry = useSelectionGeometry(() => ({
  frame: frame.value,
  workspace: workspace.value,
  node: contextStage.value && canvasState.value === 'ready'
    && projected?.version === editor.version && projected.selection === editor.selection && projected.viewport === viewport.value
    ? editor.selection : null,
  version: editor.version,
  viewport: viewport.value,
}), send)
defineExpose({ selectionGeometry: geometry.anchor })
const selectionActionsHidden = computed(() => !!inlineId.value || flushing.value || drag.interacting.value)
const selectionPosition = computed(() => tray.value || context.value ? null : geometry.position.value)
const selectionActions = [
  { icon: 'duplicate', label: 'Duplicate', run: duplicate },
  { icon: 'copy', label: 'Copy', run: copy },
  { icon: 'paste', label: 'Paste', run: paste },
  { icon: 'delete', label: 'Delete', run: remove },
] as const

function runSelectionAction(action: typeof selectionActions[number]) {
  if (selectionActionsHidden.value) return
  const focused = document.activeElement?.closest('.context-selection-actions')
  action.run()
  if (focused && !selected.value) {
    void nextTick(() => trayTrigger('insert')?.focus())
  }
}

watch([theme, panel, viewport, width, height, scale, canvasState, frame, () => editor.version, () => editor.selection],
  geometry.refresh, { flush: 'post' })

let loadedFrame: HTMLIFrameElement | null = null
function canvasLoaded(event: Event) {
  const loaded = frame.value
  if (!loaded || event.currentTarget !== loaded) return
  if (loadedFrame === loaded) startCanvas()
  else loadedFrame = loaded
}
watch(() => pending.value || inlineDirty.value || flushing.value, waiting => {
  if (waiting) window.addEventListener('beforeunload', warn)
  else window.removeEventListener('beforeunload', warn)
}, { flush: 'sync' })

function requestSave(action: () => void = () => void draft.save()) {
  if (saveRequest || !base.value || previewSession.value) return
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
  if (!record(value) || typeof value.id !== 'string' || value.id !== inlineId.value
    || typeof value.node !== 'string' || (value.field !== 'text' && value.field !== 'label')
    || typeof value.base !== 'string' || value.base.length > 16384
    || typeof value.sequence !== 'number' || !Number.isSafeInteger(value.sequence)) return false
  const { id, node, field, base: original, sequence, text } = value
  const widget = editor.tree && locate(editor.tree.elements, node)?.node
  const type = widget && registeredWidget(widget)?.canvas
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
  if (data.kind === 'preview-held') {
    if (previewSession.value?.canvas && !previewOpen.value && data.request === previewSession.value.id
      && typeof data.held === 'boolean' && Object.keys(data).length === 4) {
      clearTimeout(previewTimer)
      if (data.held) previewOpen.value = true
      else {
        previewError.value = 'Finish composing text before opening the preview.'
        void closePreview()
      }
    }
    return
  }
  if (data.kind === 'ready' && canvasState.value === 'loading') {
    connected = true
    send({ kind: 'widgets', catalog: props.widgets })
    snapshot()
    sendDecoration()
    return
  }
  if (data.kind === 'initialized' && connected && canvasState.value === 'loading') {
    clearTimeout(canvasTimer)
    canvasState.value = 'ready'
    return
  }
  if (canvasState.value !== 'ready' || !editor.tree) return
  if (data.kind === 'inline-state' && typeof data.id === 'string' && data.id.length <= 64) {
    if (data.closed === true && data.id === inlineId.value) {
      inlineId.value = undefined
      inlineDirty.value = false
      canvasComposing.value = false
      inlineError.value = ''
    } else if (typeof data.dirty === 'boolean') {
      inlineId.value = data.id
      inlineDirty.value = data.dirty
      canvasComposing.value = data.composing === true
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
  if (data.kind === 'selection-geometry') {
    geometry.receive(data)
    return
  }
  if (data.kind === 'paint') drag.painted(editor.version)
  if (data.kind === 'select' && (data.node === null || typeof data.node === 'string')) {
    if (tray.value && !drag.interacting.value) closeTray()
    select(data.node)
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

function updateTitle(title: string) {
  editor.transact(tree => { tree.settings.title = title }, 'page:title')
}

function canMove(direction: MoveDirection) {
  if (!editor.tree || !editor.selection) return false
  const to = keyboardLocation(editor.tree, editor.selection, direction)
  return !!to && eligibleLocation(editor.tree, { kind: 'move', id: editor.selection }, to)
}

function move(direction: MoveDirection) {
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

function trayTrigger(kind: Tray) {
  return Array.from(shell.value?.querySelectorAll<HTMLButtonElement>(`[data-tray-trigger="${kind}"]`) ?? [])
    .find(button => button.getClientRects().length > 0)
}

function openTray(kind: Tray, trigger?: HTMLElement) {
  if (drag.interacting.value) return
  if (tray.value === kind) { closeTray(true); return }
  if (!tray.value && panel.value !== 'layers') panelBeforeTray = panel.value
  dismissContext()
  trayReturn = trigger ?? trayTrigger(kind) ?? null
  tray.value = kind
  panel.value = kind === 'layers' ? 'layers' : 'canvas'
  void nextTick(() => {
    const selector = kind === 'insert' ? '.palette button:not(:disabled)' : '.layer-label'
    const selected = kind === 'layers' ? navigator.value?.querySelector<HTMLButtonElement>('.layer-label[aria-pressed="true"]') : null
    const target = selected ?? navigator.value?.querySelector<HTMLButtonElement>(selector)
      ?? navigator.value?.querySelector<HTMLButtonElement>('.tray-close')
    target?.focus()
  })
}

function closeTray(restore = false) {
  const previous = tray.value
  if (!previous) return
  const trigger = trayReturn
  trayReturn = null
  tray.value = null
  panel.value = panelBeforeTray
  dismissContext()
  if (restore) void nextTick(() => {
    const target = trigger?.getClientRects().length ? trigger : trayTrigger(previous)
    target?.focus({ preventScroll: true })
  })
}

function clickOutsideTray(event: PointerEvent) {
  if (!tray.value || drag.interacting.value || !(event.target instanceof Element)) return
  if (navigator.value?.contains(event.target) || menu.value?.contains(event.target) || event.target.closest('[data-tray-trigger]')) return
  closeTray()
}

function showPanel(destination: 'layers' | 'canvas' | 'inspector', event: MouseEvent) {
  if (focusDock.value && destination === 'layers') {
    openTray('layers', event.currentTarget as HTMLElement)
    return
  }
  closeTray()
  panel.value = destination
  if (contextStage.value && destination === 'inspector') inspectorVisible.value = true
}

function closeInspector() {
  inspectorVisible.value = false
  void nextTick(() => inspectorToggle.value?.focus({ preventScroll: true }))
}

watch(() => layout.value.navigator, () => {
  if (tray.value === 'insert') closeTray()
  trayReturn = null
  tray.value = focusDock.value && panel.value === 'layers' ? 'layers' : null
})

async function openPalette(event: MouseEvent) {
  if (focusDock.value || contextStage.value) { openTray('insert', event.currentTarget as HTMLElement); return }
  panel.value = 'layers'
  await nextTick()
  navigator.value?.querySelector<HTMLButtonElement>('.palette button:not(:disabled)')?.focus()
}

function openInline() {
  if (editor.selection && frame.value && canvasState.value === 'ready') {
    closeTray()
    panel.value = 'canvas'
    frame.value.focus()
    send({ kind: 'edit', node: editor.selection, version: editor.version })
  }
}

function shortcut(key: string, control: boolean, alt: boolean, shift: boolean) {
  if (key === 'Escape') {
    if (context.value) dismissContext(true)
    else if (tray.value) closeTray(true)
    drag.clear()
    return true
  }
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
  if (event.isComposing || previewSession.value) return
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

function measureWorkspace() {
  const element = workspace.value
  if (!element || !element.clientHeight) return
  const style = getComputedStyle(element)
  workspaceWidth.value = Math.max(1, element.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight))
  const inset = parseFloat(style.getPropertyValue('--pa-workspace-height-inset')) || 76
  height.value = Math.max(320, element.clientHeight - inset)
  geometry.refresh()
}

let observer: ResizeObserver | undefined
onMounted(() => {
  window.addEventListener('message', receive)
  window.addEventListener('keydown', keydown)
  document.addEventListener('pointerdown', clickOutsideTray)
  observer = new ResizeObserver(measureWorkspace)
  if (workspace.value) observer.observe(workspace.value)
  void draft.open()
})
onUnmounted(() => {
  window.removeEventListener('message', receive)
  window.removeEventListener('keydown', keydown)
  document.removeEventListener('pointerdown', clickOutsideTray)
  window.removeEventListener('beforeunload', warn)
  clearTimeout(canvasTimer)
  clearTimeout(saveRequest?.timer)
  clearTimeout(previewTimer)
  observer?.disconnect()
  drag.clear()
  draft.stop()
})
</script>

<template>
  <div ref="shell" class="editor-shell" :data-panel="panel" :data-tray="tray" :data-inspector-visible="inspectorVisible" @click="dismissContext()"
    @compositionstart="hostComposing = true" @compositionend="hostComposing = false"
    @pointermove="drag.move" @pointerup="drag.end($event)" @pointercancel="drag.end($event, true)" @lostpointercapture="drag.end($event, true)">
    <header class="editor-bar">
      <div class="brand"><span class="brand-mark"><EditorIcon name="mark" /></span><div><h1>PageAssembly</h1>
        <span>{{ editor.tree?.settings.title || 'Untitled page' }}</span></div></div>
      <div class="editor-controls" :class="{ 'focus-dock': focusDock }">
        <button v-if="focusDock" class="focus-dock-panel" data-tray-trigger="insert" type="button" aria-controls="editor-navigator"
          :aria-expanded="tray === 'insert'" @click="openTray('insert', $event.currentTarget as HTMLElement)"><EditorIcon name="plus" />Insert</button>
        <button v-if="focusDock" class="focus-dock-panel" data-tray-trigger="layers" type="button" aria-controls="editor-navigator"
          :aria-expanded="tray === 'layers'" @click="openTray('layers', $event.currentTarget as HTMLElement)"><EditorIcon name="layers" />Layers</button>
        <ViewportControls v-model:viewport="viewport" :width="width">
          <ZoomControl v-if="layout.zoom === 'dock'" v-model="zoom" />
        </ViewportControls>
        <button v-if="focusDock" ref="inspectorToggle" class="focus-dock-panel" type="button" aria-controls="editor-inspector"
          :aria-expanded="inspectorVisible" @click="inspectorVisible = !inspectorVisible"><EditorIcon name="inspector" />Inspector</button>
      </div>
      <DocumentActions :status="status" :phase="phase" :inline-dirty="inlineDirty"
        :can-undo="!!editor.undoSteps.length" :can-redo="!!editor.redoSteps.length"
        :can-save="canSave" :can-preview="canPreview" :preserve-focus="preserveEditFocus"
        @undo="editor.undo()" @redo="editor.redo()" @save="requestSave()" @preview="openPreview">
        <EditorAppearanceControl :theme="theme" :scheme="scheme" :theme-overridden="themeOverride !== null"
          :scheme-overridden="schemeOverride !== null" :preserve-focus="preserveEditFocus"
          @theme="setAppearanceTheme" @scheme="setAppearanceScheme" />
      </DocumentActions>
    </header>
    <div v-if="phase === 'error' || phase === 'conflict' || inlineError || editor.error || previewError" class="notice" role="alert"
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
      <template v-else><span class="notice-message"><EditorIcon name="warning" />{{ inlineError || editor.error || previewError }}</span></template>
      <p v-if="inlineError && (phase === 'error' || phase === 'conflict')">{{ inlineError }}</p>
      <p v-if="previewError && (phase === 'error' || phase === 'conflict' || inlineError || editor.error)">{{ previewError }}</p>
    </div>
    <nav class="panel-tabs" aria-label="Editor panels">
      <button v-for="tab in (['layers', 'canvas', 'inspector'] as const)" :key="tab" type="button"
        :data-tray-trigger="focusDock && tab === 'layers' ? 'layers' : undefined"
        :aria-pressed="panel === tab && (!focusDock || tab !== 'layers' || tray === 'layers')" @click="showPanel(tab, $event)">
        <EditorIcon :name="tab === 'canvas' ? 'desktop' : tab" />{{ tab }}
      </button>
      <button v-if="focusDock" data-tray-trigger="insert" type="button" aria-controls="editor-navigator"
        :aria-expanded="tray === 'insert'" @click="openTray('insert', $event.currentTarget as HTMLElement)"><EditorIcon name="plus" />Insert</button>
    </nav>
    <aside id="editor-navigator" ref="navigator" class="panel navigator" :aria-label="tray === 'insert' ? 'Insert tray' : focusDock ? 'Layers tray' : contextStage ? 'Layers' : 'Widgets and layers'">
      <div v-if="focusDock || (contextStage && tray === 'insert')" class="tray-header">
        <h2>{{ tray === 'insert' ? 'Insert' : 'Layers' }}</h2>
        <button type="button" class="pa-icon-button tray-close" aria-label="Close tray" @click="closeTray(true)"><EditorIcon name="close" /></button>
      </div>
      <h2 v-if="layout.navigator === 'layers-first'" class="structure-heading">Structure</h2>
      <template v-for="region in navigatorOrder" :key="region">
        <WidgetPalette v-if="region === 'palette'" v-show="(!focusDock && !contextStage) || tray === 'insert'" :ready="!!editor.tree"
          :scope-label="selected && acceptsChildren(selected) ? 'Inside selected container' : selected ? 'After selected layer' : 'At page level'"
          @start-drag="pointerDown" @insert="onWidgetClick" />
        <EditorLayers v-else v-show="contextStage ? tray !== 'insert' : !focusDock || tray === 'layers'" :count="layers.length" :ready="!!editor.tree" :visible-layers="visibleLayers" :collapsed="collapsed"
          :selection="editor.selection" :context-node="context?.node" :drop-target="hint?.surface === 'navigator' ? hint.target : undefined"
          @toggle-branch="toggleBranch" @select="onLayerClick" @start-drag="pointerDown" @open-context="openContext" />
      </template>
    </aside>
    <div class="editor-stage">
      <div v-if="contextStage" class="context-stage-tools" role="group" aria-label="Stage controls">
        <button type="button" data-tray-trigger="insert" aria-controls="editor-navigator"
          :aria-expanded="tray === 'insert'" @click="openPalette"><EditorIcon name="plus" />Insert</button>
        <ZoomControl v-model="zoom" />
        <div v-if="selected" class="context-selection-slot">
          <div v-show="!selectionActionsHidden" class="context-selection-actions" role="group" aria-label="Selection actions"
            :data-anchored="!!selectionPosition" :style="selectionPosition || undefined">
            <button v-for="action in selectionActions" :key="action.icon" type="button" class="pa-icon-button"
              :class="{ 'pa-button-danger': action.icon === 'delete' }" :aria-label="action.label" :title="action.label"
              :disabled="action.icon === 'paste' && !editor.clipboard" @click="runSelectionAction(action)">
              <EditorIcon :name="action.icon" />
            </button>
          </div>
        </div>
        <button type="button" class="pa-icon-button context-inspector-toggle" aria-label="Toggle Inspector" title="Toggle Inspector"
          aria-controls="editor-inspector" :aria-expanded="inspectorVisible"
          @click="inspectorVisible = !inspectorVisible"><EditorIcon name="inspector" /></button>
      </div>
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
          <iframe v-if="canvasState !== 'error'" :key="channel" ref="frame" title="Page canvas" sandbox="allow-scripts" referrerpolicy="no-referrer" @load="canvasLoaded" :class="{ 'canvas-starting': canvasState === 'loading' }" :src="`${canvas}#${channel}`"
            :style="{ width: `${width}px`, height: `${height / scale}px`, transform: `scale(${scale})` }"></iframe>
        </div>
        <div v-else-if="phase === 'loading'" class="loading" aria-label="Loading draft" aria-busy="true"><span></span><span></span><span></span></div>
        <div v-else class="workspace-empty"><EditorIcon name="warning" /><strong>Draft unavailable</strong><p>Retry loading from the message above.</p></div>
      </main>
    </div>
    <aside id="editor-inspector" ref="inspector" class="panel inspector" aria-label="Inspector">
      <EditorInspector :selected="selected" :tabs="tabs" :viewport="viewport" :settings="editor.tree?.settings"
        :style-defaults="styleDefaults" :canvas-ready="canvasState === 'ready'" :has-clipboard="!!editor.clipboard"
        :change-control="changeControl" :can-move="canMove"
        @inline="openInline" @move="move" @duplicate="duplicate" @copy="copy" @paste="paste" @remove="remove" @update-title="updateTitle">
        <button v-if="focusDock" type="button" class="pa-icon-button focus-inspector-close" aria-label="Close Inspector"
          @click="closeInspector"><EditorIcon name="close" /></button>
      </EditorInspector>
    </aside>
    <footer class="workbench-footer">
      <p class="selection-path"><EditorIcon name="container" /> Page
        <template v-if="selected"><EditorIcon name="chevron" />{{ registeredWidget(selected)?.label ?? selected.type }}</template>
      </p>
      <div v-if="layout.zoom === 'footer'" class="workbench-footer-actions">
        <button type="button" class="inspector-toggle" :aria-pressed="inspectorVisible" @click="inspectorVisible = !inspectorVisible">
          <EditorIcon name="inspector" />Inspector
        </button>
        <ZoomControl v-model="zoom" />
      </div>
      <span v-else class="focus-layer-count">{{ layers.length }} {{ layers.length === 1 ? 'layer' : 'layers' }}</span>
    </footer>
    <div class="sr-only" aria-live="polite">{{ feedback }}</div>
    <DragPreview :state="drag.preview" :target="hint?.target" />
    <DraftPreview v-if="previewOpen" :url="preview" :initial-viewport="viewport" @close="closePreview" />
    <div v-if="context" ref="menu" class="context" role="group" aria-label="Layer actions"
      :style="{ left: `${context.x}px`, top: `${context.y}px` }" @click.stop @keydown.tab="tabFromContext">
      <button type="button" @click="layerAction(duplicate, true)">Duplicate</button>
      <button type="button" @click="layerAction(copy)">Copy</button>
      <button type="button" :disabled="!editor.clipboard" @click="layerAction(paste, true)">Paste</button>
      <button type="button" class="pa-button-danger" @click="layerAction(remove, true)">Delete</button>
    </div>
  </div>
</template>

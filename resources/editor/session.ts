import { defineStore } from 'pinia'
import { computed, ref, shallowRef } from 'vue'
import type { Document, Element } from '../document/document'
import { documentKey, locate, normalize } from './commands'

type Snapshot = { tree: Document; selection: string | null }
type Step = { before: Snapshot; after: Snapshot; group?: string; at: number }
const historyLimit = 50

export const useEditor = defineStore('editor', () => {
  const tree = shallowRef<Document>()
  const selection = ref<string | null>(null)
  const version = ref(0)
  const error = ref('')
  const undoSteps = shallowRef<Step[]>([])
  const redoSteps = shallowRef<Step[]>([])
  const clipboard = shallowRef<Element>()
  const selected = computed(() => tree.value && selection.value ? locate(tree.value.elements, selection.value) : undefined)

  function set(snapshot: Snapshot) {
    selection.value = snapshot.selection && locate(snapshot.tree.elements, snapshot.selection) ? snapshot.selection : null
    tree.value = snapshot.tree
    version.value++
  }

  function load(document: Document) {
    undoSteps.value = []
    redoSteps.value = []
    error.value = ''
    set({ tree: document, selection: null })
  }

  function transact(change: (draft: Document) => string | null | void, group?: string) {
    if (!tree.value) return false
    const before = { tree: tree.value, selection: selection.value }
    try {
      const draft = structuredClone(before.tree)
      const next = change(draft)
      const canonical = normalize(draft)
      error.value = ''
      if (documentKey(canonical) === documentKey(before.tree)) return false
      const after = { tree: canonical, selection: next === undefined ? before.selection : next }
      const at = performance.now()
      const last = undoSteps.value.at(-1)
      if (group && last?.group === group && at - last.at < 750) {
        undoSteps.value = [...undoSteps.value.slice(0, -1), { ...last, after, at }]
      } else {
        undoSteps.value = [...undoSteps.value.slice(1 - historyLimit), { before, after, group, at }]
      }
      redoSteps.value = []
      set(after)
      return true
    } catch (failure) {
      error.value = failure instanceof Error ? failure.message : 'The edit could not be applied.'
      return false
    }
  }

  function undo() {
    const step = undoSteps.value.at(-1)
    if (!step) return
    undoSteps.value = undoSteps.value.slice(0, -1)
    redoSteps.value = [...redoSteps.value, step]
    set(step.before)
  }

  function redo() {
    const step = redoSteps.value.at(-1)
    if (!step) return
    redoSteps.value = redoSteps.value.slice(0, -1)
    undoSteps.value = [...undoSteps.value, step]
    set(step.after)
  }

  return { tree, version, selection, selected, clipboard, error, undoSteps, redoSteps, load, transact, undo, redo }
})

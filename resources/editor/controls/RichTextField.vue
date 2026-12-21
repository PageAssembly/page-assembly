<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { EditorContent, useEditor } from '@tiptap/vue-3'
import { StarterKit } from '@tiptap/starter-kit'
import { TextAlign } from '@tiptap/extension-text-align'
import { TextSelection } from '@tiptap/pm/state'
import type { Editor, ChainedCommands } from '@tiptap/core'
import type { Json } from '../../document/document'
import { emptyRichText, isRichLink, type RichNode } from '../../document/rich-text'
import { richTextValue, sanitizeRichPaste, textAlignments } from './rich-text-editor'
import EditorIcon from '../ui/EditorIcon.vue'
import type { Field } from './types'

const props = defineProps<Field & { commit: (value: Json, coalesce: boolean) => boolean }>()
const toolbar = ref(0)
const url = ref('')
const editingLink = ref(false)
const invalidLink = ref(false)
const linkInput = ref<HTMLInputElement>()
let separateStep = false

function applyCanonical(instance: Editor, value: RichNode, anchor: number, head: number) {
  const target = instance.schema.nodeFromJSON(value)
  if (instance.state.doc.eq(target)) return
  instance.commands.command(({ tr }) => {
    tr.replaceWith(0, tr.doc.content.size, target.content)
    tr.setSelection(TextSelection.between(
      tr.doc.resolve(Math.min(anchor, tr.doc.content.size)),
      tr.doc.resolve(Math.min(head, tr.doc.content.size)),
    ))
    tr.setMeta('preventUpdate', true)
    return true
  })
}

// Use an allowlisted data attribute so the authenticated shell can keep its style CSP.
const RichTextAlign = TextAlign.extend({
  addGlobalAttributes() {
    return [{
      types: this.options.types,
      attributes: {
        textAlign: {
          default: null,
          parseHTML: element => textAlignments.find(value => value === (element.dataset.textAlign || element.style.textAlign)) ?? null,
          renderHTML: attributes => attributes.textAlign ? { 'data-text-align': attributes.textAlign } : {},
        },
      },
    }]
  },
})

const editor = useEditor({
  injectCSS: false,
  extensions: [
    StarterKit.configure({
      undoRedo: false,
      horizontalRule: false,
      trailingNode: false,
      link: { openOnClick: false, autolink: false, linkOnPaste: false, isAllowedUri: isRichLink, HTMLAttributes: { target: null } },
    }),
    RichTextAlign.configure({ types: ['heading', 'paragraph'] }),
  ],
  content: (props.value ?? emptyRichText) as RichNode,
  editorProps: {
    attributes: { 'aria-label': props.control.label, role: 'textbox', 'aria-multiline': 'true', 'data-rich-text-input': '' },
    transformPastedHTML: sanitizeRichPaste,
    handleClick: (_view, _position, event) => {
      if (event.target instanceof Element && event.target.closest('a')) event.preventDefault()
      return false
    },
  },
  onTransaction: () => { toolbar.value++ },
  onUpdate: ({ editor: instance, transaction }) => {
    const value = richTextValue(instance.getJSON())
    const { anchor, head } = instance.state.selection
    if (!props.commit(value, !separateStep && !transaction.getMeta('paste') && !transaction.getMeta('uiEvent'))) {
      const before = transaction.mapping.invert()
      applyCanonical(instance, (props.value ?? emptyRichText) as RichNode, before.map(anchor), before.map(head))
    }
  },
})

watch(() => props.value, value => {
  const instance = editor.value
  if (!instance) return
  const { anchor, head } = instance.state.selection
  applyCanonical(instance, (value ?? emptyRichText) as RichNode, anchor, head)
})
watch([editor, () => props.invalid, () => props.describedBy], ([instance, invalid, description]) => {
  instance?.view.dom.setAttribute('aria-invalid', String(Boolean(invalid)))
  if (description) instance?.view.dom.setAttribute('aria-describedby', description)
  else instance?.view.dom.removeAttribute('aria-describedby')
})

function run(action: (chain: ChainedCommands) => ChainedCommands) {
  const instance = editor.value
  if (!instance) return
  separateStep = true
  try {
    action(instance.chain().focus()).run()
  } finally {
    separateStep = false
  }
}

function active(name: string | Record<string, unknown>, attrs?: Record<string, unknown>) {
  // Selection-only transactions update the pressed state without changing the model.
  if (!toolbar.value || !editor.value) return false
  return typeof name === 'string' ? editor.value.isActive(name, attrs) : editor.value.isActive(name)
}

const formats = [
  { label: 'Bold', name: 'bold', action: (chain: ChainedCommands) => chain.toggleBold() },
  { label: 'Italic', name: 'italic', action: (chain: ChainedCommands) => chain.toggleItalic() },
  { label: 'Underline', name: 'underline', action: (chain: ChainedCommands) => chain.toggleUnderline() },
  { label: 'Strikethrough', name: 'strike', action: (chain: ChainedCommands) => chain.toggleStrike() },
  { label: 'Unordered list', name: 'bulletList', action: (chain: ChainedCommands) => chain.toggleBulletList() },
  { label: 'Ordered list', name: 'orderedList', action: (chain: ChainedCommands) => chain.toggleOrderedList() },
  { label: 'Blockquote', name: 'blockquote', action: (chain: ChainedCommands) => chain.toggleBlockquote() },
  { label: 'Inline code', name: 'code', action: (chain: ChainedCommands) => chain.toggleCode() },
  { label: 'Code block', name: 'codeBlock', action: (chain: ChainedCommands) => chain.toggleCodeBlock() },
] as const
const levels = [1, 2, 3, 4, 5, 6] as const

function changeBlock(event: Event) {
  const value = (event.target as HTMLSelectElement).value
  const level = levels.find(level => String(level) === value)
  run(chain => level ? chain.setHeading({ level }) : chain.setParagraph())
}

async function editLink() {
  url.value = editor.value?.getAttributes('link').href ?? ''
  invalidLink.value = false
  editingLink.value = true
  await nextTick()
  linkInput.value?.focus()
}

function saveLink() {
  if (!isRichLink(url.value)) {
    invalidLink.value = true
    return
  }
  run(chain => chain.extendMarkRange('link').setLink({ href: url.value }))
  editingLink.value = false
}

function closeLink(remove = false) {
  editingLink.value = false
  if (remove) run(chain => chain.extendMarkRange('link').unsetLink())
  else editor.value?.commands.focus()
}
</script>

<template>
  <div class="rich-field">
    <div class="rich-toolbar" role="group" :aria-label="`${control.label} formatting`">
      <select aria-label="Text block" :value="levels.find(level => active('heading', { level })) ?? ''" @change="changeBlock">
        <option value="">Paragraph</option>
        <option v-for="level in levels" :key="level" :value="level">Heading {{ level }}</option>
      </select>
      <div class="format-segments" role="group" aria-label="Text alignment">
        <button v-for="alignment in textAlignments" :key="alignment" type="button" class="pa-icon-button" :title="alignment"
          :aria-label="alignment" :aria-pressed="active({ textAlign: alignment })"
          @mousedown.prevent @click="run(chain => chain.setTextAlign(alignment))"><EditorIcon :name="alignment" /></button>
      </div>
      <div class="rich-marks">
        <button v-for="format in formats" :key="format.name" type="button" class="pa-icon-button" :title="format.label"
          :aria-label="format.label" :aria-pressed="active(format.name)" @mousedown.prevent @click="run(format.action)">
          <EditorIcon :name="format.name" />
        </button>
        <button type="button" class="pa-icon-button" title="Link" aria-label="Link" :aria-pressed="active('link')"
          @mousedown.prevent @click="editLink"><EditorIcon name="link" /></button>
      </div>
    </div>
    <div v-if="editingLink" class="rich-link" @keydown.esc.stop.prevent="closeLink()">
      <input ref="linkInput" v-model="url" aria-label="Rich text link URL" :aria-invalid="invalidLink"
        inputmode="url" placeholder="/path or https://…" @keydown.enter.prevent="saveLink">
      <button type="button" @click="saveLink">Apply link</button>
      <button v-if="active('link')" type="button" @click="closeLink(true)">Remove link</button>
      <button type="button" @click="closeLink()">Cancel</button>
      <small v-if="invalidLink" role="alert">Enter a valid link URL.</small>
    </div>
    <EditorContent :editor="editor" />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import type { Breakpoints, Viewport } from '../../document/document'
import { randomUuid } from '../../document/uuid'
import { previewMessage } from '../preview-bridge'
import ViewportControls from './ViewportControls.vue'

const props = defineProps<{ url: string; initialViewport: Viewport }>()
const emit = defineEmits<{ close: [] }>()
const dialog = ref<HTMLDialogElement>()
const frame = ref<HTMLIFrameElement>()
const close = ref<HTMLButtonElement>()
const channel = ref('')
const sizes = ref<Breakpoints>()
const viewport = ref(props.initialViewport)
const failed = ref(false)
const width = computed(() => {
  if (!sizes.value) return 960
  return viewport.value === 'desktop' ? Math.max(960, sizes.value.tablet + 1) : sizes.value[viewport.value]
})
let timer: ReturnType<typeof setTimeout> | undefined

function load() {
  if (failed.value) close.value?.focus()
  clearTimeout(timer)
  sizes.value = undefined
  failed.value = false
  channel.value = randomUuid()
  timer = setTimeout(() => { failed.value = true }, 8000)
}

function receive(event: MessageEvent<unknown>) {
  const message = previewMessage(event, frame.value?.contentWindow, channel.value)
  if (!dialog.value?.open || failed.value || !message) return
  if (message.kind === 'draft-preview-close') {
    if (sizes.value) dialog.value.close()
  } else if (!sizes.value) {
    clearTimeout(timer)
    sizes.value = { tablet: message.tablet, mobile: message.mobile }
  }
}

onMounted(() => {
  window.addEventListener('message', receive)
  dialog.value?.showModal()
  load()
})
onUnmounted(() => {
  window.removeEventListener('message', receive)
  clearTimeout(timer)
})
</script>

<template>
  <dialog ref="dialog" class="draft-preview" aria-labelledby="draft-preview-title" aria-describedby="draft-preview-description"
    @pointerdown.stop @click.stop @close="emit('close')">
    <header class="draft-preview-bar">
      <div>
        <h2 id="draft-preview-title">Draft preview</h2>
        <p id="draft-preview-description">Showing the saved draft. Unsaved changes stay in the editor.</p>
      </div>
      <button ref="close" autofocus type="button" @click="dialog?.close()">Close preview</button>
      <ViewportControls v-if="sizes" v-model:viewport="viewport" :width="width" />
    </header>
    <div class="draft-preview-viewport" aria-label="Preview viewport" role="region" tabindex="0">
      <p v-if="!sizes && !failed" class="draft-preview-status" role="status">Loading preview…</p>
      <div v-if="failed" class="draft-preview-status" role="alert">
        <p>The draft preview could not load.</p>
        <button type="button" @click="load()">Retry preview</button>
      </div>
      <iframe v-if="channel && !failed" :key="channel" ref="frame" title="Saved draft preview" sandbox="allow-scripts"
        referrerpolicy="no-referrer" :src="`${url}#${channel}`" :class="{ 'draft-preview-loading': !sizes }"
        :style="{ width: `${width}px` }"></iframe>
    </div>
  </dialog>
</template>

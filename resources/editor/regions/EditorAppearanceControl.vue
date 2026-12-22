<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref } from 'vue'
import { schemes, themes, type ColorScheme, type ThemeId } from '../appearance'
import EditorIcon from '../ui/EditorIcon.vue'

defineProps<{
  theme: ThemeId; scheme: ColorScheme; themeOverridden: boolean; schemeOverridden: boolean
  preserveFocus: () => boolean
}>()
const emit = defineEmits<{ theme: [id: ThemeId | null]; scheme: [mode: ColorScheme | null] }>()
const root = ref<HTMLElement>()
const trigger = ref<HTMLButtonElement>()
const open = ref(false)

function close(restore = false) {
  open.value = false
  if (restore) trigger.value?.focus({ preventScroll: true })
}

function escape(event: KeyboardEvent) {
  if (!open.value) return
  event.stopPropagation()
  event.preventDefault()
  close(true)
}

function reset(event: MouseEvent, preference: 'theme' | 'scheme') {
  const button = event.currentTarget as HTMLButtonElement
  const restore = document.activeElement === button
  if (preference === 'theme') emit('theme', null)
  else emit('scheme', null)
  if (restore) void nextTick(() => {
    button.closest('fieldset')?.querySelector<HTMLButtonElement>('[aria-pressed="true"]')?.focus({ preventScroll: true })
  })
}

function outside(event: PointerEvent) {
  if (open.value && event.target instanceof Node && !root.value?.contains(event.target)) close()
}

function focusOut(event: FocusEvent) {
  if (event.relatedTarget instanceof Node && !root.value?.contains(event.relatedTarget)) close()
}

onMounted(() => document.addEventListener('pointerdown', outside))
onUnmounted(() => document.removeEventListener('pointerdown', outside))
</script>

<template>
  <div ref="root" class="appearance-control" @focusout="focusOut"
    @pointerdown="preserveFocus() && $event.preventDefault()">
    <button ref="trigger" class="pa-icon-button appearance-trigger" type="button" aria-label="Editor appearance"
      title="Editor appearance" aria-controls="pa-appearance-options" :aria-expanded="open"
      @click="open = !open" @keydown.esc="escape">
      <EditorIcon name="appearance" />
    </button>
    <div v-if="open" id="pa-appearance-options" class="appearance-options"
      @keydown.esc.stop.prevent="close(true)">
      <fieldset>
        <legend>Editor theme</legend>
        <div class="appearance-choices">
          <button v-for="(entry, id) in themes" :key="id" type="button" :aria-pressed="theme === id" @click="emit('theme', id)">
            {{ entry.label }}
          </button>
        </div>
        <button type="button" class="appearance-reset" :disabled="!themeOverridden" @click="reset($event, 'theme')">Reset theme</button>
      </fieldset>
      <fieldset>
        <legend>Color scheme</legend>
        <div class="appearance-choices">
          <button v-for="(label, mode) in schemes" :key="mode" type="button" :aria-pressed="scheme === mode" @click="emit('scheme', mode)">
            {{ label }}
          </button>
        </div>
        <button type="button" class="appearance-reset" :disabled="!schemeOverridden" @click="reset($event, 'scheme')">Reset color scheme</button>
      </fieldset>
    </div>
  </div>
</template>

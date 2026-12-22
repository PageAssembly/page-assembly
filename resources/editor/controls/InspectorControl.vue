<script setup lang="ts">
import { nextTick, ref, useId } from 'vue'
import EditorIcon from '../ui/EditorIcon.vue'
import { registry } from './registry'
import type { Field } from './types'
import type { Json } from '../../document/document'

const props = defineProps<Field & {
  revision: string; resettable: boolean; showSource: boolean; canvasReady: boolean
  commit?: (value: Json, coalesce: boolean) => boolean
}>()
const emit = defineEmits<{ update: [value: Json | undefined]; inline: []; discard: [] }>()
const description = useId()
const root = ref<HTMLElement>()

async function restore(discard: boolean) {
  if (discard) emit('discard')
  else emit('update', undefined)
  await nextTick()
  const inputs = [...root.value?.querySelectorAll<HTMLElement>('input:not(:disabled), select:not(:disabled), textarea, [role="textbox"], .format-segments button') ?? []]
  const target = inputs.find(input => input.getAttribute('aria-label') === props.control.label)
    ?? inputs.find(input => input.getAttribute('aria-pressed') === 'true')
    ?? inputs[0]
  target?.focus()
}
</script>

<template>
  <div ref="root" class="control-field" :data-control="control.key" :data-control-type="control.type" :data-source="showSource && value !== undefined ? 'local' : undefined">
    <div class="field-heading">
      <span>{{ control.label }}</span>
      <span v-if="showSource && value !== undefined" class="field-source" title="Local override">Local</span>
      <button v-if="resettable" type="button" class="field-reset pa-icon-button" :title="`Reset ${control.label}`"
        :aria-label="`Reset ${control.label}`" @click="restore(false)"><EditorIcon name="undo" /></button>
    </div>
    <component :is="registry[control.type]" :key="revision" :control="control" :rule="rule" :value="value"
      :fallback="fallback" :options="options" :invalid="invalid" :described-by="invalid ? description : undefined"
      :commit="commit" @update="emit('update', $event)" />
    <small v-if="invalid" :id="description" role="alert">Enter a valid {{ control.label.toLowerCase() }}. The previous value still applies.</small>
    <button v-if="invalid" type="button" class="field-discard" @click="restore(true)">Discard invalid edit</button>
    <small v-if="!invalid && showSource && value === undefined && fallback !== undefined" class="field-source">Inherited</small>
    <button v-if="control.inline" type="button" :disabled="!canvasReady" @click="emit('inline')">Edit on canvas</button>
  </div>
</template>

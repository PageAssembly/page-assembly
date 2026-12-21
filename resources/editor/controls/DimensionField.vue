<script setup lang="ts">
import { computed } from 'vue'
import { resolveRule, type Json } from '../../document/document'
import type { Field } from './types'

const props = defineProps<Field>()
const emit = defineEmits<{ update: [value: Json | undefined] }>()
type Dimension = { value: number; unit: string }
const current = computed(() => (props.value ?? props.fallback) as Dimension | undefined)
const units = computed(() => resolveRule(props.rule.properties?.unit).enum ?? [])
const range = computed(() => resolveRule(props.rule.properties?.value))

function changeAmount(event: Event) {
  const input = event.target as HTMLInputElement
  if (input.validity.badInput || input.value === '') emit('update', null)
  else emit('update', { value: input.valueAsNumber, unit: current.value?.unit ?? 'px' })
}
</script>

<template>
  <div class="dimension-field">
    <input type="number" :aria-label="control.label" :aria-invalid="invalid" :aria-describedby="describedBy"
      :value="value ? current?.value : ''" :placeholder="current?.value === undefined ? undefined : String(current.value)"
      :min="range.minimum" :max="range.maximum" @input="changeAmount">
    <select :aria-label="`${control.label} unit`" :disabled="invalid" :value="current?.unit ?? 'px'"
      @change="emit('update', { value: current?.value ?? 0, unit: ($event.target as HTMLSelectElement).value })">
      <option v-for="unit in units" :key="unit" :value="unit">{{ unit }}</option>
    </select>
  </div>
</template>

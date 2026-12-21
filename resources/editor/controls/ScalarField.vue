<script setup lang="ts">
import type { Json } from '../../document/document'
import type { Field } from './types'

const props = defineProps<Field>()
const emit = defineEmits<{ update: [value: Json | undefined] }>()

function edit(event: Event) {
  const input = event.target as HTMLInputElement
  if (props.control.type === 'number') emit('update', input.validity.badInput || input.value === '' ? null : input.valueAsNumber)
  else if (props.rule.pattern && !input.value) emit('update', null)
  else emit('update', input.value)
}

function choose(event: Event) {
  const value = (event.target as HTMLSelectElement).value
  if (value === '') emit('update', undefined)
  else {
    const option = props.options.find(option => String(option.value) === value)
    if (option) emit('update', option.value)
  }
}
</script>

<template>
  <select v-if="control.type === 'select'" :aria-label="control.label" :aria-invalid="invalid" :value="value ?? ''" @change="choose">
    <option value="">{{ fallback === undefined ? 'Default' : (options.find(option => option.value === fallback)?.label ?? String(fallback)) }}</option>
    <option v-if="value !== undefined && !options.some(option => option.value === value)" :value="value">{{ value }} (unavailable)</option>
    <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
  </select>
  <textarea v-else-if="control.type === 'textarea'" :aria-label="control.label" :aria-invalid="invalid" :value="String(value ?? fallback ?? '')"
    :maxlength="rule.maxLength" @input="edit"></textarea>
  <input v-else-if="control.type === 'toggle'" type="checkbox" :aria-label="control.label" :aria-invalid="invalid"
    :checked="Boolean(value ?? fallback)" @change="emit('update', ($event.target as HTMLInputElement).checked)">
  <div v-else-if="control.type === 'color'" class="color-field">
    <input type="color" :aria-label="`Pick ${control.label.toLowerCase()}`"
      :value="String(value ?? fallback ?? '#000000')" @input="edit">
    <input :aria-label="control.label" :aria-invalid="invalid" :value="value ?? ''" :placeholder="String(fallback ?? '#rrggbb')"
      :maxlength="rule.maxLength" @change="edit">
  </div>
  <input v-else-if="control.type === 'url' || control.type === 'media'" type="text"
    :aria-label="control.label" :aria-invalid="invalid" :value="value ?? ''" :maxlength="rule.maxLength"
    :inputmode="control.type === 'url' ? 'url' : 'text'" :placeholder="control.type === 'media' ? 'Asset UUID' : '/path or https://…'"
    @change="edit">
  <input v-else :type="control.type === 'number' ? 'number' : 'text'" :aria-label="control.label" :aria-invalid="invalid"
    :value="value ?? (control.type === 'text' && rule.pattern === undefined ? fallback : '') ?? ''"
    :placeholder="fallback === undefined ? undefined : String(fallback)"
    :min="rule.minimum" :max="rule.maximum" :maxlength="rule.maxLength" @input="edit">
</template>

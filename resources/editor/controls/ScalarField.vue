<script setup lang="ts">
import { computed } from 'vue'
import EditorIcon from '../ui/EditorIcon.vue'
import type { Json } from '../../document/document'
import type { Field } from './types'

const props = defineProps<Field>()
const emit = defineEmits<{ update: [value: Json | undefined] }>()

const alignments = ['left', 'center', 'right', 'start', 'end'] as const
const alignmentOptions = computed(() => alignments.flatMap(name =>
  props.options.filter(option => option.value === name).map(option => ({ ...option, icon: name }))))
const alignment = computed(() => props.control.key === 'align' && props.control.type === 'select'
  && props.options.length > 0 && alignmentOptions.value.length === props.options.length
  && (props.value === undefined || props.options.some(option => option.value === props.value)))
const lineHeight = computed(() => props.control.key === 'line_height' && props.control.type === 'number')

function displayed(value: Json | undefined) {
  return typeof value === 'number' && lineHeight.value ? value / 10 : value
}

function edit(event: Event) {
  const input = event.target as HTMLInputElement
  if (props.control.type === 'number') {
    const number = lineHeight.value ? Number((input.valueAsNumber * 10).toPrecision(12)) : input.valueAsNumber
    emit('update', input.validity.badInput || input.value === '' ? null : number)
  } else if (props.rule.pattern && !input.value) emit('update', null)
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
  <div v-if="alignment" class="format-segments" role="group" :aria-label="control.label">
    <button v-for="option in alignmentOptions" :key="option.value" class="pa-icon-button" type="button" :title="option.label"
      :aria-label="option.label" :aria-pressed="option.value === (value ?? fallback)" @click="emit('update', option.value)">
      <EditorIcon :name="option.icon" />
    </button>
  </div>
  <select v-else-if="control.type === 'select'" :aria-label="control.label" :aria-invalid="invalid" :aria-describedby="describedBy" :value="value ?? ''" @change="choose">
    <option value="">{{ fallback === undefined ? 'Default' : (options.find(option => option.value === fallback)?.label ?? String(fallback)) }}</option>
    <option v-if="value !== undefined && !options.some(option => option.value === value)" :value="value">{{ value }} (unavailable)</option>
    <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
  </select>
  <textarea v-else-if="control.type === 'textarea'" :aria-label="control.label" :aria-invalid="invalid" :aria-describedby="describedBy" :value="String(value ?? fallback ?? '')"
    :maxlength="rule.maxLength" @input="edit"></textarea>
  <input v-else-if="control.type === 'toggle'" type="checkbox" :aria-label="control.label" :aria-invalid="invalid" :aria-describedby="describedBy"
    :checked="Boolean(value ?? fallback)" @change="emit('update', ($event.target as HTMLInputElement).checked)">
  <div v-else-if="control.type === 'color'" class="color-field">
    <input type="color" :aria-label="`Pick ${control.label.toLowerCase()}`"
      :value="String(value ?? fallback ?? '#000000')" @input="edit">
    <input :aria-label="control.label" :aria-invalid="invalid" :aria-describedby="describedBy" :value="value ?? ''" :placeholder="String(fallback ?? '#rrggbb')"
      :maxlength="rule.maxLength" @change="edit">
  </div>
  <input v-else-if="control.type === 'url' || control.type === 'media'" type="text"
    :aria-label="control.label" :aria-invalid="invalid" :aria-describedby="describedBy" :value="value ?? ''" :maxlength="rule.maxLength"
    :inputmode="control.type === 'url' ? 'url' : 'text'" :placeholder="control.type === 'media' ? 'Asset UUID' : '/path or https://…'"
    @change="edit">
  <input v-else :type="control.type === 'number' ? 'number' : 'text'" :aria-label="control.label" :aria-invalid="invalid" :aria-describedby="describedBy"
    :value="displayed(value) ?? (control.type === 'text' && rule.pattern === undefined ? fallback : '') ?? ''"
    :placeholder="fallback === undefined ? undefined : String(displayed(fallback))"
    :min="lineHeight && rule.minimum !== undefined ? rule.minimum / 10 : rule.minimum"
    :max="lineHeight && rule.maximum !== undefined ? rule.maximum / 10 : rule.maximum" :step="lineHeight ? 0.1 : undefined" :maxlength="rule.maxLength" @input="edit">
</template>

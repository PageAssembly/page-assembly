<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { fieldRule, propDefault, type Document, type Element, type Json, type StyleState, type Viewport } from '../../document/document'
import { designTokens, inherited, states } from '../../document/styles'
import { registry } from './registry'
import type { Control, Tab } from './types'

const props = defineProps<{
  node: Element; tabs: Tab[]; viewport: Viewport; settings: Document['settings']; styleDefaults: Document['settings']; canvasReady: boolean
  change: (binding: Tab['binding'], key: string, value: Json | undefined, state: StyleState, coalesce?: boolean) => boolean
}>()
const emit = defineEmits<{ inline: [] }>()
const active = ref('Content')
const state = ref<StyleState>('default')
const invalid = ref(new Set<string>())
const revisions = ref(new Map<string, number>())
const design = computed(() => designTokens(props.settings, props.styleDefaults))
const tab = computed(() => props.tabs.find(tab => tab.label === active.value) ?? props.tabs[0])
watch([active, state, () => props.viewport, () => props.node.id], () => {
  invalid.value.clear()
  revisions.value.clear()
})

function visible(control: Control) {
  return !control.when || Object.entries(control.when).every(([key, value]) => (props.node.props[key] ?? false) === value)
}

function field(control: Control) {
  const binding = tab.value.binding
  const rule = fieldRule(props.node, binding, control.key)
  const value = binding === 'props' ? props.node.props[control.key] : props.node.styles[props.viewport]?.[state.value]?.[control.key]
  const fallback = binding === 'props' ? propDefault(props.node, control.key) : inherited(props.node, props.viewport, state.value, control.key, design.value)
  const choices = control.tokens ? Object.keys(design.value[control.tokens]).sort()
    : rule.enum ?? Object.keys(control.labels ?? {}).map(key => rule.type === 'integer' ? Number(key) : key)
  return { control, rule, value, fallback,
    options: choices.map(value => ({ value, label: control.labels?.[String(value)] ?? String(value) })),
    invalid: invalid.value.has(control.key),
    ...(control.type === 'rich-text' ? { commit: (value: Json, coalesce: boolean) => update(control, value, coalesce) } : {}) }
}

function update(control: Control, value: Json | undefined, coalesce = true) {
  if (value === undefined && invalid.value.has(control.key)) {
    revisions.value.set(control.key, (revisions.value.get(control.key) ?? 0) + 1)
  }
  const accepted = props.change(tab.value.binding, control.key, value, state.value, coalesce)
  if (accepted) invalid.value.delete(control.key)
  else invalid.value.add(control.key)
  return accepted
}

function resettable(control: Control) {
  const { value, fallback } = field(control)
  return value !== undefined && (tab.value.binding === 'styles' || value !== fallback) || invalid.value.has(control.key)
}
</script>

<template>
  <template v-if="tab">
    <div class="control-tabs" role="group" aria-label="Widget settings">
      <button v-for="item in tabs" :key="item.label" type="button" :aria-pressed="active === item.label"
        @click="active = item.label">{{ item.label }}</button>
    </div>
    <label v-if="tab.binding === 'styles'" class="style-state">
      <span>State · {{ viewport }}</span>
      <select v-model="state" aria-label="Style state">
        <option v-for="item in states" :key="item" :value="item">{{ item === 'default' ? 'Normal' : item === 'hover' ? 'Hover' : 'Focus' }}</option>
      </select>
    </label>
    <fieldset v-for="section in tab.sections" :key="section.label" class="control-section">
      <legend v-if="tab.binding === 'styles'">{{ section.label }}</legend>
      <template v-for="control in section.controls" :key="control.key">
        <div v-if="visible(control)" class="control-field">
          <div class="field-heading">
            <span>{{ control.label }}</span>
            <button type="button" :aria-label="`Reset ${control.label}`" :disabled="!resettable(control)" @click="update(control, undefined)">Reset</button>
          </div>
          <component :is="registry[control.type]" :key="`${node.id}:${tab.binding === 'styles' ? viewport + ':' + state : 'props'}:${revisions.get(control.key) ?? 0}`" v-bind="field(control)" @update="update(control, $event)" />
          <small v-if="invalid.has(control.key)" role="alert">Enter a valid {{ control.label.toLowerCase() }}.</small>
          <small v-else-if="tab.binding === 'styles' && field(control).value === undefined">
            {{ field(control).fallback === undefined ? 'Default' : 'Inherited' }}
          </small>
          <button v-if="control.inline" type="button" :disabled="!canvasReady" @click="emit('inline')">Edit on canvas</button>
        </div>
      </template>
    </fieldset>
  </template>
</template>

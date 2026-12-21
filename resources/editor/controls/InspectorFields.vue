<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { fieldRule, propDefault, type Document, type Element, type Json, type StyleState, type Viewport } from '../../document/document'
import { designTokens, inherited, states } from '../../document/styles'
import InspectorControl from './InspectorControl.vue'
import EditorIcon from '../ui/EditorIcon.vue'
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
  if (value === undefined && invalid.value.has(control.key)) discard(control)
  const accepted = props.change(tab.value.binding, control.key, value, state.value, coalesce)
  if (accepted) invalid.value.delete(control.key)
  else invalid.value.add(control.key)
  return accepted
}

function discard(control: Control) {
  invalid.value.delete(control.key)
  revisions.value.set(control.key, (revisions.value.get(control.key) ?? 0) + 1)
}

const sections = computed(() => tab.value.sections.map(section => {
  const controls = section.controls.filter(visible)
  const boxes = ['margin', 'padding'].filter(group =>
    ['top', 'right', 'bottom', 'left'].every(side =>
      controls.some(control => control.key === group + '_' + side && control.type === 'dimension')))
  return {
    ...section,
    groups: [
      { name: '', controls: controls.filter(control => !boxes.some(box => control.key === box || control.key.startsWith(box + '_'))) },
      ...boxes.map(box => ({
        name: box,
        controls: ['_top', '_left', '_right', '_bottom', ''].flatMap(suffix =>
          controls.filter(control => control.key === box + suffix)),
      })),
    ].filter(group => group.controls.length),
  }
}))

function controlProps(control: Control) {
  const data = field(control)
  return {
    ...data,
    revision: `${props.node.id}:${tab.value.binding === 'styles' ? props.viewport + ':' + state.value : 'props'}:${revisions.value.get(control.key) ?? 0}`,
    resettable: data.value !== undefined && (tab.value.binding === 'styles' || data.value !== data.fallback),
    showSource: tab.value.binding === 'styles',
    canvasReady: props.canvasReady,
  }
}
</script>

<template>
  <div class="inspector-tools">
    <slot name="selection" />
    <div class="control-tabs" role="group" aria-label="Widget settings">
      <button v-for="item in tabs" :key="item.label" type="button" :aria-pressed="tab === item"
        @click="active = item.label">{{ item.label }}</button>
    </div>
    <label v-if="tab.binding === 'styles'" class="style-state">
      <span class="responsive-badge"><EditorIcon :name="viewport" />{{ viewport }}</span>
      <select v-model="state" aria-label="Style state">
        <option v-for="item in states" :key="item" :value="item">{{ item === 'default' ? 'Normal' : item === 'hover' ? 'Hover' : 'Focus' }}</option>
      </select>
    </label>
  </div>
  <details v-for="section in sections" :key="tab.label + section.label" class="control-section" open>
    <summary><EditorIcon name="chevron" />{{ section.label }}</summary>
    <div v-for="group in section.groups" :key="group.name" :class="group.name ? 'box-model' : 'section-fields'" :data-box="group.name || undefined">
      <span v-if="group.name" class="box-label">{{ group.name }}</span>
      <InspectorControl v-for="control in group.controls" :key="control.key" v-bind="controlProps(control)"
        @update="update(control, $event)" @discard="discard(control)" @inline="emit('inline')" />
    </div>
  </details>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { resolveRule, type Json } from '../../document/document'
import EditorIcon from '../ui/EditorIcon.vue'
import type { Field } from './types'

const props = defineProps<Field>()
const emit = defineEmits<{ update: [value: Json | undefined] }>()
type Item = { text: string }
const items = computed(() => (props.value ?? []) as Item[])
const itemRule = computed(() => resolveRule(props.rule.items))

function update(index: number, patch: Partial<Item>) {
  emit('update', items.value.map((item, at) => at === index ? { ...item, ...patch } : item))
}

function move(index: number, offset: number) {
  const next = [...items.value]
  const [item] = next.splice(index, 1)
  next.splice(index + offset, 0, item)
  emit('update', next)
}
</script>

<template>
  <ol v-if="items.length" class="collection-items">
    <li v-for="(item, index) in items" :key="index">
      <input :aria-label="`${control.label} ${index + 1}`" :value="item.text"
        :maxlength="itemRule.properties?.text.maxLength" @input="update(index, { text: ($event.target as HTMLInputElement).value })">
      <div class="field-actions">
        <button type="button" class="pa-icon-button" title="Move up" :aria-label="`Move item ${index + 1} up`" :disabled="index === 0" @click="move(index, -1)"><EditorIcon name="up" /></button>
        <button type="button" class="pa-icon-button" title="Move down" :aria-label="`Move item ${index + 1} down`" :disabled="index === items.length - 1" @click="move(index, 1)"><EditorIcon name="down" /></button>
        <button type="button" class="pa-icon-button pa-button-danger" title="Remove item" :aria-label="`Remove item ${index + 1}`"
          @click="emit('update', items.filter((_, at) => at !== index))"><EditorIcon name="close" /></button>
      </div>
    </li>
  </ol>
  <button type="button" :disabled="items.length >= (rule.maxItems ?? 0)"
    @click="emit('update', [...items, { text: '' }])">Add item</button>
</template>

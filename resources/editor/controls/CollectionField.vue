<script setup lang="ts">
import { computed } from 'vue'
import { resolveRule, type Json } from '../../document/document'
import type { Field } from './types'

const props = defineProps<Field>()
const emit = defineEmits<{ update: [value: Json | undefined] }>()
type Item = { text: string; mark?: string }
const items = computed(() => (props.value ?? []) as Item[])
const rich = computed(() => props.control.type === 'rich-text')
const itemRule = computed(() => resolveRule(props.rule.items))
const marks = computed(() => resolveRule(itemRule.value.properties?.mark).enum ?? [])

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
      <textarea v-if="rich" :aria-label="`${control.label} ${index + 1}`" :value="item.text"
        :maxlength="itemRule.properties?.text.maxLength" @input="update(index, { text: ($event.target as HTMLTextAreaElement).value })"></textarea>
      <input v-else :aria-label="`${control.label} ${index + 1}`" :value="item.text"
        :maxlength="itemRule.properties?.text.maxLength" @input="update(index, { text: ($event.target as HTMLInputElement).value })">
      <select v-if="rich" :aria-label="`Format segment ${index + 1}`" :value="item.mark"
        @change="update(index, { mark: ($event.target as HTMLSelectElement).value })">
        <option v-for="mark in marks" :key="mark" :value="mark">{{ mark }}</option>
      </select>
      <div class="field-actions">
        <button type="button" :aria-label="`Move item ${index + 1} up`" :disabled="index === 0" @click="move(index, -1)">Up</button>
        <button type="button" :aria-label="`Move item ${index + 1} down`" :disabled="index === items.length - 1" @click="move(index, 1)">Down</button>
        <button type="button" :aria-label="`Remove item ${index + 1}`"
          @click="emit('update', items.filter((_, at) => at !== index))">Remove</button>
      </div>
    </li>
  </ol>
  <button type="button" :disabled="items.length >= (rule.maxItems ?? 0)"
    @click="emit('update', [...items, rich ? { text: '', mark: 'plain' } : { text: '' }])">{{ rich ? 'Add segment' : 'Add item' }}</button>
</template>

<script setup lang="ts">
import type { Viewport } from '../../document/document'
import EditorIcon from '../ui/EditorIcon.vue'

defineProps<{ width: number }>()
const viewport = defineModel<Viewport>('viewport', { required: true })
const zoom = defineModel<number | 'fit'>('zoom', { required: true })
</script>

<template>
  <div class="viewport-controls" role="group" aria-label="Viewport">
    <div class="viewport-picker">
      <button v-for="size in (['desktop', 'tablet', 'mobile'] as const)" :key="size" type="button" class="viewport"
        :title="size" :aria-label="size" :aria-pressed="viewport === size" @click="viewport = size">
        <EditorIcon :name="size" /><span>{{ size }}</span>
      </button>
    </div>
    <span class="viewport-width">{{ width }} px</span>
    <label class="zoom-label"><select v-model="zoom" aria-label="Canvas zoom">
      <option value="fit">Fit</option><option v-for="percent in [50, 75, 100, 125]" :key="percent" :value="percent">{{ percent }}%</option>
    </select></label>
  </div>
</template>

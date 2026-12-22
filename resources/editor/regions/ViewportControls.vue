<script setup lang="ts">
import type { Viewport } from '../../document/document'
import EditorIcon from '../ui/EditorIcon.vue'

defineProps<{ width: number }>()
const viewport = defineModel<Viewport>('viewport', { required: true })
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
    <slot />
  </div>
</template>

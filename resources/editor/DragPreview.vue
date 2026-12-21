<script setup lang="ts">
import { computed, type ShallowRef } from 'vue'
import type { DragPreview } from './use-drag'

const props = defineProps<{ state: Readonly<ShallowRef<DragPreview | undefined>> }>()
const preview = computed(() => props.state.value)
const position = computed(() => {
  if (!preview.value) return
  const { x, y } = preview.value.point
  const leftOfPointer = x > window.innerWidth / 2

  return {
    left: `${x + (leftOfPointer ? -16 : 16)}px`,
    top: `${Math.max(8, Math.min(y + 12, window.innerHeight - 60))}px`,
    transform: leftOfPointer ? 'translateX(-100%)' : undefined,
  }
})
</script>

<template>
  <div v-if="preview" class="drag-preview" :data-widget="preview.type" :style="position" aria-hidden="true">
    <strong>{{ preview.label }}</strong>
    <span v-if="preview.type.toLowerCase() !== preview.label.toLowerCase()">{{ preview.type }}</span>
  </div>
</template>

<style scoped>
.drag-preview {
  position: fixed;
  z-index: 20;
  pointer-events: none;
  user-select: none;
  display: grid;
  justify-items: start;
  gap: 2px;
  max-width: min(220px, calc(50vw - 24px));
  padding: 6px 10px;
  border-radius: 8px;
  background: var(--paper);
  color: #202b26;
  box-shadow: 0 4px 16px #21372a38;
  line-height: 1.25;
}
.drag-preview > * {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.drag-preview strong { font-weight: 650; }
.drag-preview[data-widget="heading"] strong { font-size: 16px; }
.drag-preview[data-widget="button"] strong { padding: 2px 6px; border-radius: 4px; background: var(--accent); color: var(--paper); }
.drag-preview span { color: var(--muted); font-size: 12px; }
</style>

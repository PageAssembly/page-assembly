<script setup lang="ts">
import { computed, type ShallowRef } from 'vue'
import type { Target } from './commands'
import type { DragPreview } from './use-drag'

const props = defineProps<{ state: Readonly<ShallowRef<DragPreview | undefined>>; target?: Target }>()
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
    <span :data-valid="Boolean(target)">{{ target ? `Drop ${target.side}` : 'No drop target' }}</span>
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
  border-radius: var(--pa-ui-radius-popover);
  background: var(--pa-ui-surface);
  color: var(--pa-ui-text);
  box-shadow: var(--pa-ui-shadow-popover);
  line-height: 1.25;
}
.drag-preview > * {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.drag-preview strong { font-weight: var(--pa-ui-weight-emphasis); }
.drag-preview[data-widget="pageassembly:heading"] strong { font-size: var(--pa-ui-type-heading); }
.drag-preview[data-widget="pageassembly:button"] strong { padding: 2px 6px; border-radius: var(--pa-ui-radius-small); background: var(--pa-ui-action); color: var(--pa-ui-on-action); }
.drag-preview span[data-valid="true"] { color: var(--pa-ui-selected-text); }
.drag-preview span { color: var(--pa-ui-text-muted); font-size: var(--pa-ui-type-caption); }
</style>

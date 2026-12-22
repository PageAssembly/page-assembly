<script setup lang="ts">
import EditorIcon from '../ui/EditorIcon.vue'

defineProps<{ status: string; phase: string; inlineDirty: boolean; canUndo: boolean; canRedo: boolean; canSave: boolean }>()
defineEmits<{ undo: []; redo: []; save: [] }>()
</script>

<template>
  <div class="editor-actions">
    <slot />
    <span class="save-status" role="status" :data-phase="phase">
      <EditorIcon v-if="status === 'Saved'" name="check" />{{ status }}
    </span>
    <button type="button" class="pa-icon-button" aria-label="Undo" title="Undo · Ctrl or Command + Z" :disabled="!canUndo" @pointerdown="inlineDirty && $event.preventDefault()" @click="$emit('undo')"><EditorIcon name="undo" /></button>
    <button type="button" class="pa-icon-button" aria-label="Redo" title="Redo" :disabled="!canRedo" @pointerdown="inlineDirty && $event.preventDefault()" @click="$emit('redo')"><EditorIcon name="redo" /></button>
    <button type="button" class="pa-button-primary" :disabled="!canSave" @click="$emit('save')">Save</button>
  </div>
</template>

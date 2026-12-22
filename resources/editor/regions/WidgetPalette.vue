<script setup lang="ts">
import { widgetTypes, type Source, type WidgetType } from '../commands'
import EditorIcon from '../ui/EditorIcon.vue'

defineProps<{ ready: boolean; scopeLabel: string }>()
defineEmits<{ startDrag: [event: PointerEvent, source: Source]; insert: [type: WidgetType] }>()
</script>

<template>
  <section class="widget-palette">
    <h2><EditorIcon name="plus" />Add widget</h2>
    <p class="palette-scope">{{ scopeLabel }}</p>
    <div class="palette">
      <button v-for="type in widgetTypes" :key="type" type="button" :disabled="!ready"
        @pointerdown="$emit('startDrag', $event, { kind: 'insert', type })" @click="$emit('insert', type)">
        <EditorIcon :name="type" /><span>{{ type }}</span>
      </button>
    </div>
  </section>
</template>

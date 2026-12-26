<script setup lang="ts">
import { type Source, type WidgetType } from '../commands'
import { paletteCategories } from '../widgets'
import EditorIcon from '../ui/EditorIcon.vue'

const categories = paletteCategories()

defineProps<{ ready: boolean; scopeLabel: string }>()
defineEmits<{ startDrag: [event: PointerEvent, source: Source]; insert: [type: WidgetType] }>()
</script>

<template>
  <section class="widget-palette">
    <h2><EditorIcon name="plus" />Add widget</h2>
    <p class="palette-scope">{{ scopeLabel }}</p>
    <template v-for="[category, widgets] in categories" :key="category">
      <h3 v-if="categories.size > 1 || category !== 'basic'">{{ category }}</h3>
      <div class="palette">
        <button v-for="widget in widgets" :key="widget.id" type="button" :disabled="!ready"
          @pointerdown="$emit('startDrag', $event, { kind: 'insert', type: widget.id })" @click="$emit('insert', widget.id)">
          <EditorIcon :name="widget.icon" /><span>{{ widget.label }}</span>
        </button>
      </div>
    </template>
  </section>
</template>

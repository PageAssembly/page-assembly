<script setup lang="ts">
import { computed } from 'vue'
import type { Declarations, Element } from '../document/document'
import { knownType, type Target } from './commands'

const props = defineProps<{
  node: Element; selection: string | null; hint?: Target; viewport: 'desktop' | 'tablet' | 'mobile'
}>()
const kind = computed(() => knownType(props.node))
const layout = computed(() => kind.value === 'container' && ['row', 'grid'].includes(String(props.node.props.layout)) ? String(props.node.props.layout) : 'stack')
const label = computed(() => kind.value === 'button' ? props.node.props.label : props.node.props.text)
const heading = computed(() => `h${props.node.props.level}`)
const declarations = computed<Declarations>(() => ({
  ...props.node.styles.desktop?.default,
  ...props.node.styles[props.viewport]?.default,
}))
</script>

<template>
  <article
    class="canvas-node" :class="{ selected: selection === node.id }" :data-node="node.id" :data-layout="layout"
    :data-edge="hint?.id === node.id ? hint.side : undefined" :data-axis="hint?.id === node.id ? hint.axis : undefined"
    :aria-label="kind ?? node.type"
  >
    <button class="canvas-grip" type="button" data-grip :aria-label="`Select or drag ${kind ?? node.type}`"></button>
    <div class="node-content" :style="{
      padding: declarations.padding === undefined ? undefined : `${declarations.padding}px`,
      color: declarations.color,
      textAlign: declarations.align,
    }">
      <component :is="heading" v-if="kind === 'heading'" data-inline="text">{{ label }}</component>
      <p v-else-if="kind === 'text'" data-inline="text">{{ label }}</p>
      <span v-else-if="kind === 'button'" class="preview-button" data-inline="label">{{ label }}</span>
      <div v-else-if="kind === 'image'" class="image-placeholder" role="img" :aria-label="String(node.props.alt || 'Image placeholder')">
        {{ node.props.alt || 'Image placeholder' }}
      </div>
      <p v-else-if="kind !== 'container'" class="widget-placeholder">Unsupported widget · {{ node.type }} v{{ node.widget_version }}</p>
      <div v-if="node.children.length || kind === 'container'" class="child-list" :data-layout="layout" :data-list="node.id"
        :style="{ gap: declarations.gap === undefined ? undefined : `${declarations.gap}px` }">
        <p v-if="!node.children.length" class="container-placeholder">Drop widgets here</p>
        <CanvasNode v-for="child in node.children" :key="child.id" :node="child" :selection="selection" :hint="hint" :viewport="viewport" />
      </div>
    </div>
  </article>
</template>

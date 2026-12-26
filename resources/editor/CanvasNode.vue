<script setup lang="ts">
import { computed } from 'vue'
import type { Element } from '../document/document'
import EditorIcon from './ui/EditorIcon.vue'
import RichTextPreview from './RichTextPreview'
import { emptyRichText, type RichNode } from '../document/rich-text'
import type { Target } from './commands'
import { registeredWidget } from './widgets'

const props = defineProps<{ node: Element; selection: string | null; hint?: Target }>()
const widget = computed(() => registeredWidget(props.node))
const kind = computed(() => widget.value?.canvas)
const name = computed(() => widget.value?.label ?? props.node.type)
const layout = computed(() => kind.value === 'container' ? String(props.node.props.layout) : 'stack')
const label = computed(() => kind.value === 'button' ? props.node.props.label : props.node.props.text)
const heading = computed(() => `h${props.node.props.level}`)
const richText = computed(() => (props.node.props.rich_text ?? emptyRichText) as RichNode)
const details = computed(() => props.node.props.details as { text: string }[] | undefined)
</script>

<template>
  <article
    class="canvas-node" :class="{ selected: selection === node.id }" :data-node="node.id" :data-kind="widget?.id ?? 'unknown'" :data-layout="layout"
    :data-edge="hint?.id === node.id ? hint.side : undefined" :data-axis="hint?.id === node.id ? hint.axis : undefined"
    :aria-label="name"
  >
    <span v-if="selection === node.id" class="canvas-selection-tag" aria-hidden="true"><EditorIcon :name="widget?.icon ?? 'container'" />{{ name }}</span>
    <button class="canvas-grip" type="button" data-grip :aria-label="`Select or drag ${name}`"></button>
    <div class="node-content">
      <component :is="heading" v-if="kind === 'heading'" data-inline="text">{{ label }}</component>
      <template v-else-if="kind === 'text'">
        <RichTextPreview v-if="node.props.formatted" :document="richText" />
        <p v-else data-inline="text">{{ label }}</p>
        <ul v-if="details?.length"><li v-for="(item, index) in details" :key="index">{{ item.text }}</li></ul>
      </template>
      <component :is="node.props.url ? 'a' : 'span'" v-else-if="kind === 'button'" class="preview-button"
        :href="node.props.url || undefined" data-inline="label" @auxclick.prevent>{{ label }}</component>
      <div v-else-if="kind === 'image'" class="image-placeholder" role="img" :aria-label="String(node.props.alt || 'Image placeholder')">
        {{ node.props.alt || 'Image placeholder' }}
      </div>
      <p v-else-if="!widget" class="widget-placeholder">Unsupported widget · {{ node.type }} v{{ node.widget_version }}</p>
      <p v-else-if="!kind" class="widget-placeholder">{{ name }}</p>
      <div v-if="node.children.length || widget?.children" class="child-list" :data-layout="layout" :data-list="node.id">
        <p v-if="!node.children.length" class="container-placeholder">Drop widgets here</p>
        <CanvasNode v-for="child in node.children" :key="child.id" :node="child" :selection="selection" :hint="hint" />
      </div>
    </div>
  </article>
</template>

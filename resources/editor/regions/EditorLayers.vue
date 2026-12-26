<script setup lang="ts">
import type { Element } from '../../document/document'
import { type Row, type Source, type Target } from '../commands'
import { layerText } from './layer-text'
import { registeredWidget } from '../widgets'
import EditorIcon from '../ui/EditorIcon.vue'

defineProps<{
  count: number
  ready: boolean
  visibleLayers: Row[]
  collapsed: ReadonlySet<string>
  selection: string | null
  contextNode?: string
  dropTarget?: Target
}>()
defineEmits<{
  toggleBranch: [id: string]
  select: [id: string]
  startDrag: [event: PointerEvent, source: Source]
  openContext: [event: MouseEvent, node: Element]
}>()
</script>

<template>
  <section class="layers-section">
    <h2><EditorIcon name="layers" />Layers <span>{{ count }}</span></h2>
    <div class="layers" data-layer-root :data-edge="dropTarget?.id === null ? 'inside' : undefined">
      <p v-if="!count" class="side-note">{{ ready ? 'Add a widget to start your layout.' : 'Waiting for the draft.' }}</p>
      <div v-for="{ node, depth } in visibleLayers" :key="node.id" class="layer" :data-layer="node.id"
        :data-edge="dropTarget?.id === node.id ? dropTarget.side : undefined"
        :style="{ '--depth': Math.min(depth - 1, 12) }">
        <button v-if="node.children.length" type="button" class="layer-disclosure pa-icon-button"
          :aria-label="`${collapsed.has(node.id) ? 'Expand' : 'Collapse'} ${(registeredWidget(node)?.label ?? node.type).toLowerCase()} layers`"
          :aria-expanded="!collapsed.has(node.id)" @click="$emit('toggleBranch', node.id)"><EditorIcon name="chevron" /></button>
        <span v-else class="layer-disclosure-spacer" aria-hidden="true"></span>
        <button type="button" class="layer-label" :aria-pressed="selection === node.id"
          @pointerdown="$emit('startDrag', $event, { kind: 'move', id: node.id })" @click="$emit('select', node.id)"
          @contextmenu.prevent="$emit('openContext', $event, node)">
          <EditorIcon :name="registeredWidget(node)?.icon ?? 'container'" />
          <span><strong>{{ registeredWidget(node)?.label ?? node.type }}</strong><small v-if="layerText(node)">{{ layerText(node) }}</small></span>
        </button>
        <button type="button" class="layer-menu pa-icon-button" :title="`Actions for ${(registeredWidget(node)?.label ?? node.type).toLowerCase()}`"
          :aria-label="`Actions for ${(registeredWidget(node)?.label ?? node.type).toLowerCase()}${layerText(node) ? ': ' + layerText(node).slice(0, 80) : ''}`"
          :aria-expanded="contextNode === node.id" @click.stop="$emit('openContext', $event, node)"><EditorIcon name="more" /></button>
      </div>
    </div>
  </section>
</template>

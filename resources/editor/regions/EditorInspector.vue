<script setup lang="ts">
import type { Document, Element, Viewport } from '../../document/document'
import { type MoveDirection } from '../commands'
import InspectorFields from '../controls/InspectorFields.vue'
import type { ControlChange, Tab } from '../controls/types'
import { layerText } from './layer-text'
import { registeredWidget } from '../widgets'
import EditorIcon from '../ui/EditorIcon.vue'

defineProps<{
  selected?: Element
  tabs: Tab[]
  viewport: Viewport
  settings?: Document['settings']
  styleDefaults: Document['settings']
  canvasReady: boolean
  hasClipboard: boolean
  changeControl: ControlChange
  canMove: (direction: MoveDirection) => boolean
}>()
defineEmits<{
  inline: []
  move: [direction: MoveDirection]
  duplicate: []
  copy: []
  paste: []
  remove: []
  updateTitle: [title: string]
}>()
</script>

<template>
  <div class="inspector-header"><EditorIcon name="inspector" /><h2>Inspector</h2><slot /></div>
  <section class="widget-settings">
    <template v-if="selected">
      <InspectorFields v-if="tabs.length && settings" :node="selected" :tabs="tabs" :viewport="viewport"
        :settings="settings" :style-defaults="styleDefaults" :canvas-ready="canvasReady" :change="changeControl" @inline="$emit('inline')">
        <template #selection>
          <div class="selection-heading">
            <EditorIcon :name="registeredWidget(selected)?.icon ?? 'layers'" />
            <div><h2 class="widget-type">{{ registeredWidget(selected)?.label ?? selected.type }}</h2>
              <p v-if="layerText(selected)">{{ layerText(selected) }}</p></div>
          </div>
        </template>
      </InspectorFields>
      <p v-else class="side-note">This widget version can be moved or copied. Its content is preserved.</p>
      <div class="inspector-actions" role="group" aria-label="Move selected layer">
        <button type="button" :disabled="!canMove('up')" title="Alt + Up" @click="$emit('move', 'up')">Up</button>
        <button type="button" :disabled="!canMove('down')" title="Alt + Down" @click="$emit('move', 'down')">Down</button>
        <button type="button" :disabled="!canMove('out')" title="Alt + Left" @click="$emit('move', 'out')">Outdent</button>
        <button type="button" :disabled="!canMove('in')" title="Alt + Right" @click="$emit('move', 'in')">Indent</button>
      </div>
      <div class="inspector-actions" role="group" aria-label="Edit selected layer">
        <button type="button" @click="$emit('duplicate')">Duplicate</button><button type="button" @click="$emit('copy')">Copy</button>
        <button type="button" :disabled="!hasClipboard" @click="$emit('paste')">Paste</button><button type="button" class="pa-button-danger" @click="$emit('remove')">Delete</button>
      </div>
    </template>
    <div v-else class="selection-heading"><EditorIcon name="layers" /><h2>Select a widget</h2></div>
  </section>
  <section class="page-settings"><h2>Page settings</h2>
    <label>Title <input :value="settings?.title || ''" :disabled="!settings" maxlength="255"
      @input="$emit('updateTitle', ($event.target as HTMLInputElement).value)"></label>
  </section>
</template>

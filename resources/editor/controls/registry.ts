import { defineAsyncComponent, type Component } from 'vue'
import type { ControlType } from './types'
import ScalarField from './ScalarField.vue'
import DimensionField from './DimensionField.vue'
import CollectionField from './CollectionField.vue'

export const registry: Record<ControlType, Component> = {
  text: ScalarField,
  textarea: ScalarField,
  number: ScalarField,
  select: ScalarField,
  toggle: ScalarField,
  color: ScalarField,
  url: ScalarField,
  media: ScalarField,
  dimension: DimensionField,
  'rich-text': defineAsyncComponent(() => import('./RichTextField.vue')),
  repeater: CollectionField,
}

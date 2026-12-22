import type { Json, StyleState, fieldRule } from '../../document/document'

export type ControlType = 'text' | 'textarea' | 'number' | 'select' | 'toggle' | 'color' | 'url' | 'media' | 'rich-text' | 'repeater' | 'dimension'
export type Control = {
  key: string
  label: string
  type: ControlType
  labels: Record<string, string> | null
  when: Record<string, boolean> | null
  tokens: 'colors' | 'fonts' | null
  inline: boolean
}
export type Tab = { label: string; binding: 'props' | 'styles'; sections: { label: string; controls: Control[] }[] }
export type ControlChange = (binding: Tab['binding'], key: string, value: Json | undefined, state: StyleState, coalesce?: boolean) => boolean
export type Metadata = Record<string, Record<number, Tab[]>>
export type Option = { value: string | number; label: string }
export type Field = {
  control: Control
  rule: ReturnType<typeof fieldRule>
  value?: Json
  fallback?: Json
  options: Option[]
  invalid?: boolean
  describedBy?: string
}

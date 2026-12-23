const presets = ['incumbent', 'workbench', 'focus', 'context'] as const
type CanvasDecoration = typeof presets[number]

export function isDecorationPreset(value: unknown): value is CanvasDecoration {
  return typeof value === 'string' && presets.some(preset => preset === value)
}

export function decorationPreset(theme: string): CanvasDecoration {
  return isDecorationPreset(theme) ? theme : 'incumbent'
}

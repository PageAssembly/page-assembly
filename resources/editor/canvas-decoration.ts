const presets = ['workbench', 'focus', 'context'] as const
type CanvasDecoration = typeof presets[number]

export function isDecorationPreset(value: unknown): value is CanvasDecoration {
  return typeof value === 'string' && presets.some(preset => preset === value)
}

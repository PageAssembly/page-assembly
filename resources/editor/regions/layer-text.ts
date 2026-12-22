import type { Element } from '../../document/document'

export function layerText(node: Element) {
  const value = node.props.text || node.props.label || node.props.alt
  return typeof value === 'string' ? value.trim() : ''
}

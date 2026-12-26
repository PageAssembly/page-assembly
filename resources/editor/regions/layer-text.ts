import type { Element } from '../../document/document'
import { registeredWidget } from '../widgets'

export function layerText(node: Element) {
  const projection = registeredWidget(node)?.canvas
  const value = projection === 'button' ? node.props.label
    : projection === 'image' ? node.props.alt
    : projection === 'heading' || projection === 'text' ? node.props.text
    : undefined
  return typeof value === 'string' ? value.trim() : ''
}

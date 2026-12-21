import type { JSONContent } from '@tiptap/core'
import { isRichLink, type RichNode } from '../../document/rich-text'

export const textAlignments = ['left', 'center', 'right', 'justify'] as const

// Persist the supported Tiptap fields and omit extension defaults that have no content meaning.
export function richTextValue(node: JSONContent): RichNode {
  const value: RichNode = { type: node.type! }
  if (node.type === 'text') value.text = node.text
  if (node.content?.length) value.content = node.content.map(richTextValue)
  if (node.marks?.length) {
    value.marks = node.marks.map(mark => mark.type === 'link'
      ? { type: mark.type, attrs: { href: mark.attrs?.href } } : { type: mark.type })
  }
  if (node.attrs?.textAlign) value.attrs = { textAlign: node.attrs.textAlign }
  if (node.type === 'heading') value.attrs = { ...value.attrs, level: node.attrs?.level }
  if (node.type === 'orderedList' && node.attrs?.start !== 1) value.attrs = { start: node.attrs?.start }
  return value
}

const discarded = 'script,style,svg,math,iframe,object,embed,template,noscript,meta,link,base,img,video,audio,source'
export function sanitizeRichPaste(html: string): string {
  const template = document.createElement('template')
  template.innerHTML = html
  for (const element of template.content.querySelectorAll(discarded)) element.remove()
  for (const element of template.content.querySelectorAll<HTMLElement>('*')) {
    const href = element.getAttribute('href')
    const start = element.getAttribute('start')
    const styles = new Map((element.getAttribute('style') ?? '').split(';').map(declaration => {
      const [property, value] = declaration.split(':', 2)
      return [property.trim().toLowerCase(), value?.trim().toLowerCase() ?? '']
    }))
    const alignment = element.dataset?.textAlign || styles.get('text-align') || element.getAttribute('align')
    for (const attribute of [...element.attributes]) element.removeAttribute(attribute.name)
    if (element.localName === 'a' && href && isRichLink(href)) element.setAttribute('href', href)
    if (element.localName === 'ol' && start && /^[1-9][0-9]{0,5}$|^1000000$/.test(start)) element.setAttribute('start', start)
    if (alignment && textAlignments.some(value => value === alignment)) element.setAttribute('data-text-align', alignment)
    const decoration = styles.get('text-decoration')?.split(/\s+/) ?? []
    const tags = [
      [/^(?:bold|bolder|[6-9]00)$/.test(styles.get('font-weight') ?? ''), 'strong'],
      [/^(?:italic|oblique)$/.test(styles.get('font-style') ?? ''), 'em'],
      [decoration.includes('underline'), 'u'],
      [decoration.includes('line-through'), 's'],
    ] as const
    for (const [enabled, tag] of tags) {
      if (!enabled) continue
      const mark = template.ownerDocument.createElement(tag)
      mark.append(...element.childNodes)
      element.append(mark)
    }
  }
  return template.innerHTML
}

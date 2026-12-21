import { defineComponent, h, type PropType, type VNodeChild } from 'vue'
import { isRichLink, type RichNode } from '../document/rich-text'

const marks: Record<string, string> = { bold: 'strong', italic: 'em', underline: 'u', strike: 's', code: 'code' }
const blocks: Record<string, string> = {
  doc: 'div', paragraph: 'p', bulletList: 'ul', orderedList: 'ol', listItem: 'li', blockquote: 'blockquote',
}

function project(node: RichNode): VNodeChild {
  if (node.type === 'text' || node.type === 'hardBreak') {
    let child: VNodeChild = node.type === 'text' ? node.text : h('br')
    for (const mark of [...(node.marks ?? [])].reverse()) {
      if (mark.type === 'link') {
        const href = mark.attrs?.href
        if (href && isRichLink(href)) child = h('a', { href, onClick: prevent, onAuxclick: prevent }, [child])
      } else if (Object.hasOwn(marks, mark.type)) {
        child = h(marks[mark.type], [child])
      }
    }
    return child
  }
  const children = node.content?.map(project)
  if (node.type === 'codeBlock') return h('pre', [h('code', children)])
  const tag = node.type === 'heading' ? `h${node.attrs?.level}` : blocks[node.type]
  const alignment = node.attrs?.textAlign
  return h(tag, {
    class: node.type === 'doc' ? 'rich-text' : alignment ? `rich-align-${alignment}` : undefined,
    start: node.type === 'orderedList' ? node.attrs?.start : undefined,
  }, children)
}

function prevent(event: Event) {
  event.preventDefault()
}

export default defineComponent({
  props: { document: { type: Object as PropType<RichNode>, required: true } },
  setup(props) {
    return () => project(props.document)
  },
})

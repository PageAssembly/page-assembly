import schema from './v2.schema.json'

export type RichMark = { type: string; attrs?: { href: string } }
export type RichNode = {
  type: string
  attrs?: { textAlign?: string; level?: number; start?: number }
  content?: RichNode[]
  text?: string
  marks?: RichMark[]
}

export const emptyRichText: RichNode = { type: 'doc', content: [{ type: 'paragraph' }] }

const urlPattern = new RegExp(schema.$defs.safeUrl.pattern.replace(/\$$/, '(?![\\s\\S])'))
export function isRichLink(url: string): boolean {
  return url.length <= schema.$defs.safeUrl.maxLength && urlPattern.test(url)
}

export function migrateSegments(segments: { text: string; mark: string }[]): RichNode {
  const marks: Record<string, string> = { strong: 'bold', emphasis: 'italic', underline: 'underline' }
  const texts = segments.filter(segment => segment.text !== '').map(({ text, mark }): RichNode =>
    marks[mark] ? { type: 'text', text, marks: [{ type: marks[mark] }] } : { type: 'text', text })
  return { type: 'doc', content: [texts.length ? { type: 'paragraph', content: texts } : { type: 'paragraph' }] }
}

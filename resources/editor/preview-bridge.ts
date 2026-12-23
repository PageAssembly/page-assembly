import { record } from './bridge'

export type PreviewMessage = { kind: 'draft-preview-close' }
  | { kind: 'draft-preview-ready'; tablet: number; mobile: number }

export function previewMessage(event: MessageEvent<unknown>, frame: Window | null | undefined, channel: string): PreviewMessage | undefined {
  const data = event.data
  if (!frame || event.source !== frame || event.origin !== 'null' || !record(data) || data.channel !== channel) return
  if (data.kind === 'draft-preview-close' && Object.keys(data).length === 2) return { kind: data.kind }
  if (data.kind === 'draft-preview-ready' && Object.keys(data).length === 4
    && typeof data.tablet === 'number' && Number.isInteger(data.tablet) && data.tablet <= 2400
    && typeof data.mobile === 'number' && Number.isInteger(data.mobile) && data.mobile >= 240 && data.mobile < data.tablet) {
    return { kind: data.kind, tablet: data.tablet, mobile: data.mobile }
  }
}

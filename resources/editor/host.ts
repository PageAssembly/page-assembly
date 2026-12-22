import { createApp } from 'vue'
import { createPinia } from 'pinia'
import EditorShell from './EditorShell.vue'
import './host.css'
import { useEditorAppearance } from './appearance'
import type { Document } from '../document/document'
import type { Metadata } from './controls/types'

const mount = document.querySelector<HTMLElement>('#pageassembly-editor')
if (mount) {
  const { api, canvas, csrf, document: documentId, controls, styleDefaults, preferenceScope } = mount.dataset
  if (api && canvas && csrf && documentId && controls) createApp(EditorShell, { api, canvas, csrf, documentId, appearance: useEditorAppearance(document.documentElement, preferenceScope), controls: JSON.parse(controls) as Metadata, styleDefaults: JSON.parse(styleDefaults ?? '{}') as Document['settings'] }).use(createPinia()).mount(mount)
}

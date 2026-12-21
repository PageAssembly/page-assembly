import { createApp } from 'vue'
import { createPinia } from 'pinia'
import EditorShell from './EditorShell.vue'
import './host.css'
import type { Document } from '../document/document'
import type { Metadata } from './controls/types'

const mount = document.querySelector<HTMLElement>('#pageassembly-editor')
if (mount) {
  const { api, canvas, csrf, document: documentId, controls, styleDefaults } = mount.dataset
  if (api && canvas && csrf && documentId && controls) createApp(EditorShell, { api, canvas, csrf, documentId, controls: JSON.parse(controls) as Metadata, styleDefaults: JSON.parse(styleDefaults ?? '{}') as Document['settings'] }).use(createPinia()).mount(mount)
}

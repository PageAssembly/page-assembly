import { createApp } from 'vue'
import { createPinia } from 'pinia'
import EditorShell from './EditorShell.vue'
import './host.css'
import { useEditorAppearance } from './appearance'
import type { Document } from '../document/document'
import { configureWidgets, type WidgetMetadata } from './widgets'

const mount = document.querySelector<HTMLElement>('#pageassembly-editor')
if (mount) {
  const { api, canvas, preview, csrf, document: documentId, widgets, styleDefaults, preferenceScope } = mount.dataset
  if (api && canvas && preview && csrf && documentId && widgets) {
    const catalog = JSON.parse(widgets) as WidgetMetadata[]
    configureWidgets(catalog)
    createApp(EditorShell, { api, canvas, preview, csrf, documentId, appearance: useEditorAppearance(document.documentElement, preferenceScope), widgets: catalog, styleDefaults: JSON.parse(styleDefaults ?? '{}') as Document['settings'] }).use(createPinia()).mount(mount)
  }
}

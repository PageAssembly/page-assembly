import { createApp } from 'vue'
import { createPinia } from 'pinia'
import EditorShell from './EditorShell.vue'
import './host.css'

const mount = document.querySelector<HTMLElement>('#pageassembly-editor')
if (mount) {
  const { api, canvas, csrf, document: documentId } = mount.dataset
  if (api && canvas && csrf && documentId) createApp(EditorShell, { api, canvas, csrf, documentId }).use(createPinia()).mount(mount)
}

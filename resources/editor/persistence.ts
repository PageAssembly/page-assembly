import { computed, shallowRef, ref, watch, type Ref } from 'vue'
import { decodeDocument, type Document } from '../document/document'
import { documentKey } from './commands'

export type ServerDraft = { tree: Document; etag: string; key: string }
export type DraftApi = { read(): Promise<ServerDraft>; write(tree: Document, etag: string): Promise<ServerDraft> }

export class ApiError extends Error {
  constructor(public readonly status: number, message: string) { super(message) }
}

export function createDraftApi(url: string, csrf: string, documentId: string): DraftApi {
  async function request(target: string, init?: RequestInit): Promise<ServerDraft> {
    const response = await fetch(target, { ...init, credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(15000) })
    if (!response.ok) {
      const body = await response.json().catch(() => undefined)
      const error = body?.errors?.[0]
      throw new ApiError(response.status, error ? `${error.code} at ${error.path}` : `Request failed (${response.status}).`)
    }
    const etag = response.headers.get('ETag')
    const { data } = await response.json()
    if (!etag || !/^"[1-9][0-9]*"$/.test(etag) || etag !== `"${data?.lock_version}"`) {
      throw new Error('The server did not supply a valid draft version.')
    }
    const tree = decodeDocument(JSON.stringify(data.draft))
    if (tree.document_id !== documentId) throw new Error('The server returned a different document.')
    return { tree, etag, key: documentKey(tree) }
  }
  return {
    read: () => request(url, { headers: { Accept: 'application/json' } }),
    write: (tree, etag) => request(`${url}/draft`, {
      method: 'PUT',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'If-Match': etag },
      body: JSON.stringify(tree),
    }),
  }
}

export function useDraft(api: DraftApi, tree: Ref<Document | undefined>, load: (tree: Document) => void, delay = 1200, pauseAutosave?: Ref<boolean>) {
  const base = shallowRef<ServerDraft>()
  const conflict = shallowRef<ServerDraft>()
  const phase = ref<'loading' | 'ready' | 'saving' | 'error' | 'conflict'>('loading')
  const error = ref('')
  const key = computed(() => tree.value ? documentKey(tree.value) : undefined)
  const dirty = computed(() => base.value !== undefined && key.value !== base.value.key)
  const uncertain = ref<string>()
  const pending = computed(() => dirty.value || uncertain.value !== undefined || phase.value === 'saving' || phase.value === 'conflict')
  let timer: ReturnType<typeof setTimeout> | undefined
  let busy = false
  let stopped = false

  function schedule() {
    clearTimeout(timer)
    if (!stopped && !pauseAutosave?.value && dirty.value && phase.value === 'ready') timer = setTimeout(() => void save(), delay)
  }

  const unwatch = watch([key, () => pauseAutosave?.value], schedule, { flush: 'sync' })

  function fail(failure: unknown) {
    error.value = failure instanceof Error ? failure.message : 'The draft could not be saved.'
    phase.value = 'error'
  }

  async function open() {
    if (busy || stopped || base.value) return
    busy = true
    phase.value = 'loading'
    try {
      base.value = await api.read()
      load(base.value.tree)
      error.value = ''
      phase.value = 'ready'
    } catch (failure) {
      fail(failure)
    } finally {
      busy = false
    }
  }

  async function reconcile() {
    const server = await api.read()
    if (server.key === key.value || server.key === base.value?.key || server.key === uncertain.value) {
      base.value = server
      uncertain.value = undefined
      return true
    }
    conflict.value = server
    phase.value = 'conflict'
    return false
  }

  async function save() {
    clearTimeout(timer)
    if (busy || stopped || !base.value || !tree.value || conflict.value || (!dirty.value && uncertain.value === undefined)) return
    busy = true
    phase.value = 'saving'
    error.value = ''
    try {
      // A transport failure may have happened after the server committed.
      if (uncertain.value !== undefined && !await reconcile()) return
      if (dirty.value && tree.value) {
        const sent = tree.value
        uncertain.value = documentKey(sent)
        try {
          base.value = await api.write(sent, base.value.etag)
          uncertain.value = undefined
        } catch (failure) {
          if (!(failure instanceof ApiError) || failure.status >= 500) throw failure
          if (failure.status !== 412) {
            uncertain.value = undefined
            throw failure
          }
          // The rejected PUT did not commit. Accept the new ETag only when
          // there is no remote document change to resolve.
          uncertain.value = undefined
          if (!await reconcile()) return
        }
      }
      phase.value = 'ready'
    } catch (failure) {
      fail(failure)
    } finally {
      busy = false
      schedule()
    }
  }

  function useServer() {
    if (!conflict.value || busy) return
    base.value = conflict.value
    conflict.value = undefined
    uncertain.value = undefined
    load(base.value.tree)
    phase.value = 'ready'
  }

  function keepLocal() {
    if (!conflict.value || busy) return
    base.value = conflict.value
    conflict.value = undefined
    uncertain.value = undefined
    phase.value = 'ready'
    void save()
  }

  function stop() {
    stopped = true
    clearTimeout(timer)
    unwatch()
  }

  return { base, conflict, phase, error, dirty, pending, open, save, useServer, keepLocal, stop }
}

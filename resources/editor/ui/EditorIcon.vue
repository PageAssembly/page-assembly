<script setup lang="ts">
const paths = {
  mark: 'M2 2h12v12H2zM7 2v12',
  preview: 'M1 8q7-9 14 0-7 9-14 0zM10 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0z',
  more: 'M3 8h.1m4.9 0h.1m4.9 0h.1',
  desktop: 'M2 3h12v8H2zM8 11v3m-3 0h6',
  tablet: 'M4 2h8v12H4zM7 12h2',
  mobile: 'M5 2h6v12H5zM7 12h2',
  undo: 'M6 3 2 7l4 4M2 7h8a4 4 0 0 1 4 4',
  redo: 'm10 3 4 4-4 4M14 7H6a4 4 0 0 0-4 4',
  check: 'm3 8 3 3 7-7',
  plus: 'M8 3v10M3 8h10',
  chevron: 'm6 4 4 4-4 4',
  layers: 'm8 2 6 3-6 3-6-3zM2 8l6 3 6-3m-12 3 6 3 6-3',
  inspector: 'M2 3h12v10H2zM9 3v10M11 6h1m-1 3h1',
  appearance: 'M2 4h12M6 2v4M2 8h12m-4-2v4M2 12h12m-9-2v4',
  container: 'M2 3h12v10H2zM4 5h8v6H4z',
  heading: 'M4 3v10m8-10v10M4 8h8',
  text: 'M3 4h10M3 7h10M3 10h10M3 13h7',
  image: 'M2 3h12v10H2zM3 11l4-4 3 3 2-2 2 2M11 6h.1',
  button: 'M2 5h12v6H2zM5 8h6',
  left: 'M2 4h12M2 7h7M2 10h12M2 13h7',
  center: 'M2 4h12M4.5 7h7M2 10h12M4.5 13h7',
  right: 'M2 4h12M7 7h7M2 10h12M7 13h7',
  justify: 'M2 4h12M2 7h12M2 10h12M2 13h12',
  start: 'M2 3v10m3-8h8M5 8h5m-5 3h8',
  end: 'M14 3v10m-3-8H3m8 3H6m5 3H3',
  bold: 'M5 13V3h4a2.5 2.5 0 0 1 0 5H5m4 0a2.5 2.5 0 0 1 0 5H5',
  italic: 'M7 3h6m-2 0L5 13m-2 0h6',
  underline: 'M4 3v5a4 4 0 0 0 8 0V3M3 14h10',
  strike: 'M4 11q1 2 4 2 4 0 4-2.5T8 8 4 5.5 8 3q3 0 4 2M2 8h12',
  bulletList: 'M3 4h.1M3 8h.1M3 12h.1M6 4h7M6 8h7M6 12h7',
  orderedList: 'M3 3h1v4M3 10q3-1 2 1l-2 2h2m2-8h6m-6 7h6',
  blockquote: 'M6 4Q3 6 3 10h4V7H4m8-3q-3 2-3 6h4V7h-3',
  code: 'm5 5-3 3 3 3m6-6 3 3-3 3m-2-8-2 10',
  codeBlock: 'M2 3h12v10H2zM6 6 4 8l2 2m4-4 2 2-2 2',
  link: 'm6 10 4-4M7 5l2-2a3 3 0 0 1 4 4l-2 2m-2 2-2 2a3 3 0 0 1-4-4l2-2',
  up: 'M8 13V3M4 7l4-4 4 4',
  down: 'M8 3v10m-4-4 4 4 4-4',
  duplicate: 'M6 6h8v8H6zM10 4V2H2v8h2',
  copy: 'M5 5h8v9H5zM10 3V2H2v9h1',
  paste: 'M5 3V2h6v1h3v11H2V3zM5 3v2h6V3M5 8h6m-6 3h4',
  delete: 'M3 4h10M6 4V2h4v2M4 4l1 10h6l1-10M7 7v4m2-4v4',
  close: 'm4 4 8 8m0-8-8 8',
  warning: 'M8 2 1.5 13h13zM8 6v3m0 2h.1',
}
defineProps<{ name: string }>()
</script>

<template>
  <svg class="pa-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
    <path :d="Object.hasOwn(paths, name) ? paths[name as keyof typeof paths] : paths.layers" fill="none" stroke="currentColor"
      :stroke-width="name === 'more' ? 2.3 : 1.4" stroke-linecap="round" stroke-linejoin="round" />
  </svg>
</template>

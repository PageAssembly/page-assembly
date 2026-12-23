<style
    @if ($nonce !== null) nonce="{{ $nonce }}" @endif
>
    :where([data-pa-document]) [data-node] { min-width: 0; }
    :where([data-pa-document]) .node-content { overflow-wrap: anywhere; }
    :where([data-pa-document]) .child-list { display: grid; gap: 8px; }
    :where([data-pa-document]) .child-list[data-layout="row"] { display: flex; }
    :where([data-pa-document]) .child-list[data-layout="row"] > [data-node] { flex: 1 1 0; }
    :where([data-pa-document]) .child-list[data-layout="grid"] { grid-template-columns: repeat(var(--pa-columns, 2), minmax(0, 1fr)); }
    :where([data-pa-document]) .node-content img { max-width: 100%; height: auto; }
    :where([data-pa-document]) :is(.pa-plain-text, .rich-text) { white-space: pre-wrap; }
    :where([data-pa-document]) .rich-align-left { text-align: left; }
    :where([data-pa-document]) .rich-align-center { text-align: center; }
    :where([data-pa-document]) .rich-align-right { text-align: right; }
    :where([data-pa-document]) .rich-align-justify { text-align: justify; }
    :where([data-pa-document]) .rich-text pre { white-space: pre-wrap; }
    {!! $css !!}
</style>
<div data-pa-document="{{ $document->documentId }}">
    @foreach ($document->elements as $node)
        @include('pageassembly::render.node', ['node' => $node])
    @endforeach
</div>

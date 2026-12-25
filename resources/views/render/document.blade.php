<div data-pa-document="{{ $document->documentId }}">
    @foreach ($document->elements as $node)
        @include('pageassembly::render.node', ['node' => $node])
    @endforeach
</div>

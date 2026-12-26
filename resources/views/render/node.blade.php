@php
    $widget = $widgets->resolve($node->type, $node->widget_version);
    $props = $node->props;
@endphp
<div data-node="{{ $node->id }}" data-kind="{{ $widget?->id ?? 'unknown' }}">
    <div class="node-content">
        @if ($widget === null)
            <p>{{ __('Unsupported widget') }}</p>
        @elseif ($widget->bladeView !== null)
            @includeIsolated($widget->bladeView, ['props' => $props, 'assets' => $assets, 'richText' => $richText])
        @endif
        @if ($node->children !== [] || $widget?->acceptsChildren)
            <div class="child-list" data-layout="{{ $widget?->canvas === 'container' ? $props->layout : 'stack' }}">
                @foreach ($node->children as $child)
                    @include('pageassembly::render.node', ['node' => $child])
                @endforeach
            </div>
        @endif
    </div>
</div>

@php
    $kind = $node->widget_version === 1 && in_array($node->type, ['container', 'heading', 'text', 'image', 'button'], true)
        ? $node->type
        : 'unknown';
    $props = $node->props;
@endphp
<div data-node="{{ $node->id }}" data-kind="{{ $kind }}">
    <div class="node-content">
        @switch($kind)
            @case('heading')
                <h{{ $props->level }}>{{ $props->text }}</h{{ $props->level }}>
                @break
            @case('text')
                @if (isset($props->formatted) && $props->formatted)
                    @if (isset($props->rich_text))
                        {{ $richText->render($props->rich_text) }}
                    @endif
                @else
                    <p class="pa-plain-text">{{ $props->text }}</p>
                @endif
                @if (! empty($props->details))
                    <ul>
                        @foreach ($props->details as $detail)
                            <li>{{ $detail->text }}</li>
                        @endforeach
                    </ul>
                @endif
                @break
            @case('image')
                @php($src = $assets->image($props->asset_id ?? null))
                @if ($src !== null)
                    <img src="{{ $src }}" alt="{{ $props->alt }}">
                @elseif ($props->alt !== '')
                    <p>{{ $props->alt }}</p>
                @endif
                @break
            @case('button')
                @if (isset($props->url))
                    <a href="{{ $props->url }}">{{ $props->label }}</a>
                @else
                    <span>{{ $props->label }}</span>
                @endif
                @break
            @case('unknown')
                <p>{{ __('Unsupported widget') }}</p>
                @break
        @endswitch
        @if ($node->children !== [] || $kind === 'container')
            <div class="child-list" data-layout="{{ $kind === 'container' ? $props->layout : 'stack' }}">
                @foreach ($node->children as $child)
                    @include('pageassembly::render.node', ['node' => $child])
                @endforeach
            </div>
        @endif
    </div>
</div>

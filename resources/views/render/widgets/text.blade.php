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

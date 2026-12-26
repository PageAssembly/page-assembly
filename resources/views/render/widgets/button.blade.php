@if (isset($props->url))
    <a href="{{ $props->url }}">{{ $props->label }}</a>
@else
    <span>{{ $props->label }}</span>
@endif

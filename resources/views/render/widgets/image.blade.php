@php($src = $assets->image($props->asset_id ?? null))
@if ($src !== null)
    <img src="{{ $src }}" alt="{{ $props->alt }}">
@elseif ($props->alt !== '')
    <p>{{ $props->alt }}</p>
@endif

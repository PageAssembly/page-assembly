<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Page canvas</title>
    <link rel="stylesheet" href="{{ route('pageassembly.editor.asset', ['asset' => 'canvas.css'], false) }}">
    <style id="pageassembly-styles" nonce="{{ $nonce }}"></style>
    <script type="module" src="{{ route('pageassembly.editor.asset', ['asset' => 'canvas.js'], false) }}" crossorigin="anonymous"></script>
</head>
<body><div id="pageassembly-canvas" data-style-defaults="{{ json_encode($styleDefaults, JSON_THROW_ON_ERROR) }}"></div></body>
</html>

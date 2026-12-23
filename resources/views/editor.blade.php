<!doctype html>
<html lang="en" data-pa-editor-theme="{{ $appearance['theme'] }}" data-pa-theme="{{ $appearance['scheme'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>PageAssembly Editor</title>
    <link rel="stylesheet" href="{{ route('pageassembly.editor.asset', ['asset' => 'host.css'], false) }}">
    <script type="module" src="{{ route('pageassembly.editor.asset', ['asset' => 'host.js'], false) }}"></script>
</head>
<body>
    <div id="pageassembly-editor" data-document="{{ $document }}"
         data-api="{{ route('pageassembly.v1.documents.show', ['document' => $document], false) }}"
         data-preview="{{ route('pageassembly.v1.documents.preview', ['document' => $document], false) }}"
         data-style-defaults="{{ json_encode($styleDefaults, JSON_THROW_ON_ERROR) }}"
         data-preference-scope="{{ $appearance['scope'] }}"
         data-controls="{{ json_encode($controls, JSON_THROW_ON_ERROR) }}"
         data-canvas="{{ route('pageassembly.editor.canvas', [], false) }}" data-csrf="{{ csrf_token() }}"></div>
</body>
</html>

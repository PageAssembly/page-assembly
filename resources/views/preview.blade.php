<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Draft preview</title>
    {{ $styles }}
</head>
<body data-tablet="{{ $breakpoints['tablet'] }}" data-mobile="{{ $breakpoints['mobile'] }}">
    <main>
        {{ $content }}
    </main>
    <script nonce="{{ $nonce }}">
        (() => {
            // Preview links can be inspected without navigating the sandbox.
            for (const type of ['click', 'auxclick', 'contextmenu', 'dragstart']) {
                document.addEventListener(type, event => {
                    if (event.target instanceof Element && event.target.closest('a')) event.preventDefault()
                })
            }
            const channel = location.hash.slice(1)
            if (window.parent === window || !/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/.test(channel)) return
            function send(kind, widths = {}) {
                window.parent.postMessage({ kind, channel, ...widths }, location.origin)
            }
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape' && !event.isComposing) {
                    event.preventDefault()
                    send('draft-preview-close')
                }
            })
            send('draft-preview-ready', {
                tablet: Number(document.body.dataset.tablet),
                mobile: Number(document.body.dataset.mobile),
            })
        })()
    </script>
</body>
</html>

@props(['scope', 'documentId', 'allows'])
@inject('publications', 'PageAssembly\PageAssembly\Rendering\PublishedRenderer')
{{ $publications->render($scope, $documentId, $allows) ?? $slot }}

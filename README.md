# PageAssembly Community

The Community package supplies the Laravel document core. It installs independently of Filament and the development playground.

## Configure the document API

Publish the configuration using `php artisan vendor:publish --tag=pageassembly-config`. Set `pageassembly.api.enabled` to `true` in the host's configuration to register the routes. Configure any custom table names before running `php artisan migrate`. The defaults are `pa_documents` and `pa_revisions`.

The default route prefix is `page-assembly/api/v1`. The default middleware uses Laravel web sessions, CSRF, authentication and the `pageassembly-documents` rate limiter. The default limit is 60 requests per minute per user. Use the host session and CSRF header for writes and send `Accept: application/json`. Send `Content-Type: application/json` when the request includes metadata or a document. The host can replace the prefix and middleware, for example to use an existing token guard.

By default, the authenticated user's identifier is both the document owner and revision author. Set `pageassembly.tenancy` to `true` and bind `PageAssembly\PageAssembly\Documents\ScopeResolver` to resolve the authenticated actor's tenant, owner and author. The resolver returns `null` when the scope is unavailable. The package rejects an absent tenant in tenancy mode. The default document policy permits owners to act in their resolved scope. For an explicit shared ownership model, register a host policy for `PageAssembly\PageAssembly\Documents\Document` with `viewAny`, `create`, `view`, `update` and `delete` abilities. Each ability receives the resolved scope. List access covers all documents in the authorized scope.

## Endpoints

Paths are relative to the configured prefix. Read and write responses wrap data under `data`. Lists use cursor pagination with 25 records per page.

| Method and path | Behavior |
|---|---|
| `GET /documents` | List active documents in the resolved scope |
| `POST /documents` | Create a document and its first immutable draft snapshot |
| `GET /documents/{document}` | Read metadata and the canonical draft |
| `PUT /documents/{document}` | Replace slug and locale |
| `DELETE /documents/{document}` | Soft-delete the document and retain its revisions |
| `POST /documents/{document}/duplicate` | Copy the current draft with a new document ID and new node IDs |
| `PUT /documents/{document}/draft` | Validate a full document and append a revision |
| `GET /documents/{document}/revisions` | List revision metadata in descending creation order |
| `GET /documents/{document}/revisions/{revision}` | Read a revision and its snapshot |
| `POST /documents/{document}/revisions/{revision}/restore` | Copy a revision into a new draft revision |

Create, update and duplicate accept only `slug` and `locale`, for example `{"slug":"about-us","locale":"en-US"}`. Slugs use lowercase ASCII alphanumerics and single hyphens between segments. Locale tags are stored in lowercase. The slug is unique per tenant, owner and locale, including retained soft-deleted documents.

Save, update, delete and restore require the strong `If-Match` version obtained from the most recent document `ETag`, such as `If-Match: "1"`. Use the unwrapped document tree as the draft request body. A successful write returns the new version and ETag, except a delete returns 204. A stale version returns 412. A missing version returns 428. An already reserved slug returns 409. Oversized JSON returns 413 and invalid documents return 422 with an `errors` array of JSON pointer `path` and machine-readable `code` pairs.

## Document contract

[The v2 schema](resources/document/v2.schema.json) supplies structural rules, widget-version defaults and limits to the PHP and [TypeScript](resources/document/document.ts) validators. Use `DocumentSchema::decode()` in PHP or `decodeDocument()` in TypeScript to parse and normalize a draft to v2. Both accept and upgrade valid [v1 documents](resources/document/v1.schema.json). The HTTP API path stays at v1.

Both validators enforce a 512 KiB UTF-8 limit for v2 (256 KiB for historical v1 input) on the input JSON and on compact JSON after defaults, with ceilings of 500 nodes, 16 element levels and 71 nested JSON containers including the root. Numbers must be finite with magnitude at most 9,007,199,254,740,991. Integral values such as `1`, `1.0` and `1e0` normalize to the same integer. Strings and keys must contain valid Unicode scalar values. Keys may not begin with U+0000.

Known leaf widgets reject children. Unknown widget types and versions preserve opaque draft props within the same resource limits, and their node envelopes, styles and descendants still undergo validation. Consumers must treat text as text and render only trusted widget implementations.

## Revision guarantees

The repository appends immutable snapshots and verifies their stored checksum and document identity on read. Schema migration operates on a copy. A restore appends a new draft and preserves prior revisions. Draft writes and restoration leave the published revision pointer untouched.

Use the document API or repository for document lifecycle writes. The repository returns materialized results for lists and exposes no revision update or delete operation. Eloquent model events guard normal revision instance updates and deletes. Direct database writes, bulk Eloquent operations and writes with model events disabled are trusted host operations outside these guarantees. The checksum verifies stored snapshot bytes and offers no protection against a database writer who can replace both snapshot and checksum.

## Open the visual editor

Enable both `pageassembly.api.enabled` and `pageassembly.editor.enabled` in the host configuration. Run the Community migrations and create a document through the API or repository. Generate the editor URL with `route('pageassembly.v1.documents.edit', ['document' => $document->id])`. The host supplies the authenticated web session, scope resolver when using tenancy, and any custom document policy. Opening the editor requires both the `view` and `update` abilities. Use HTTPS on deployed hosts and the Laravel web session and CSRF middleware for the editor.

The Composer distribution contains the compiled browser modules and styles under `resources/editor-dist`. Laravel serves them from fixed package asset routes. A production host requires PHP and the package assets included in Composer, with no npm install, Node process, or Vite server. The canvas route serves a shell with validated installation style defaults and a nonce for compiled CSS. Draft reads and writes go through the authenticated v1 API.

**Editor appearance** offers Workbench, Focus and Context, with System, Light or Dark as a separate choice. Workbench and System are the defaults. Configure host defaults with `pageassembly.editor.default_theme` and `pageassembly.editor.default_scheme`. Each browser preference is scoped to the installation, authenticated actor and tenant. Reset either choice to restore its host default. A stored Classic theme falls back to the host default and preserves the color scheme.

The editor groups nearby changes to the same field into one undo step and keeps 50 undo steps per tab. Use the Layers or Inspector controls for keyboard movement. Alt + Up/Down reorders siblings, and Alt + Right/Left indents or outdents. Use Ctrl or Command + C, V, D, Z, Shift + Z and S for internal widget copy, paste, duplicate, undo, redo and save. Use Delete to remove a selected widget. Double-click canvas text or use **Edit on canvas** to edit it. Enter or blur submits the edit. Save and Ctrl or Command + S also submit the active text before saving. Invalid text remains available for correction, and Escape discards the inline edit. If another command changes the same field or removes the widget, you can copy the pending text or undo the competing command.

Autosave waits 1.2 seconds after the last edit and skips a write if the canonical document still matches the acknowledged draft. The editor sends one conditional write at a time and uses the latest server ETag. If a response is lost, **Retry save** first compares the current server draft with the submitted snapshot. A conflicting draft leaves the local edits on screen until the author chooses the server draft or explicitly saves the local draft against the observed server version. The browser warns about navigation while changes are pending. Recovery is available in the active tab. If the canvas fails to initialize, **Retry canvas** rebuilds the preview from the current document and preserves undo history.

The Image widget displays an accessible placeholder for its asset reference. The editor preserves opaque widget data and displays a placeholder for unsupported versions. Public rendering and asset management have separate milestones.


## Declarative controls and styles

The authenticated editor serializes the PHP inspector definitions for each built-in widget version. Content fields bind to canonical props. The Style and Advanced tabs edit typed declarations for the selected viewport and state. Reset removes the declaration to reveal the inherited value. Content reset restores the widget default or clears its optional prop. Rich text stores a validated Tiptap JSON tree. The inspector supports paragraphs, headings, marks, alignment, lists, links, blockquotes and code. Its commands share the editor's undo, redo and draft persistence. Image media fields store optional asset UUIDs.

The `pageassembly.styles` configuration accepts `breakpoints` (an optional pair of integer maximum widths), `colors` (token names to six-digit hex colors) and `fonts` (token names to font families). Defaults are 768 px for tablet and 390 px for mobile. Token names use lowercase ASCII, digits, underscores and hyphens and begin with a letter. Font names accept ASCII letters, numbers, spaces and hyphens. For example, an installation can configure:

```php
'styles' => [
    'breakpoints' => ['tablet' => 820, 'mobile' => 420],
    'colors' => ['accent' => '#184f4b'],
    'fonts' => ['editorial' => 'Georgia'],
],
```

A canonical draft can set its own breakpoint pair under `settings.breakpoints` and supply local token definitions under `settings.tokens.colors` and `settings.tokens.fonts`. Document tokens override installation tokens with the same name. The declaration keys `color_token`, `background_token` and `font_token` refer to names. At a given viewport and state a resolved token takes priority over its local literal. An unresolved token leaves the local literal or the cascade in effect.

Desktop supplies base declarations, tablet applies at or below its maximum width and mobile applies at or below its smaller maximum. Normal rules apply first, followed by hover and focus-within. Within each state the narrower matching rule wins. `StyleCompiler::compile($document, StyleDefaults::configured())` produces the corresponding PHP stylesheet. Selectors use a root `data-pa-document`, node wrappers with `data-node`, and the direct `.node-content` and child-list elements. The canvas applies the same contract without network requests during editing.

Inspector fallback values use this cascade for the selected state. The literal field shows the resolved value, including any winning token, and the token field shows an inherited reference only when a token wins. Reset removes just the selected key, so resetting a token can reveal a literal in the same slot. Missing token references stay visible as unavailable. Clear a numeric, dimension, or format-constrained style declaration with its Reset button. Empty or invalid input preserves the last valid declaration.

### Rich-text content

Text widgets use `props.rich_text` for the Tiptap document when `formatted` is enabled. Store a `doc` root with block children. The shared schema lists legal
node and mark types, parent/child relations and attributes under `x-pageassembly.richText`. A field allows 12 levels, 512 nodes and 24,576 text code points.
Links use HTTP(S), same-site paths starting with one slash, or fragments. The canvas creates HTML elements from this validated structure and disables link navigation.

The schema upgrade converts the v1 segments into a paragraph with marked text and preserves their order, whitespace and content. Historical revisions stay as stored.
Saving or restoring writes a v2 revision. The editor bundle includes the [third-party license notices](resources/editor-dist/LICENSES.md).

## Blade rendering

Community renders the five built-in widgets from a selected canonical snapshot even when its editor and document API are disabled. The fragment includes scoped responsive and state styles compiled in PHP. Structured rich text uses fixed elements and validated links. Unknown widgets show a generic placeholder and their supported descendants still render.

The internal M05.01 renderer accepts a context with an optional stylesheet nonce and a map of host-authorized image URLs by asset UUID. It returns HTML and the resolved image dependencies used in that render. Missing or invalid references fall back to escaped alt text when present. The host owns snapshot selection and authorization. Use the published renderer below for host pages.

## Authenticated draft preview

With the editor and API enabled, select **Preview** in the shared toolbar to view the saved draft at desktop, tablet or mobile width. Local edits stay in the editor. Autosave pauses during preview and resumes when it closes. An already-issued save can finish while preview opens.

The editor uses `GET {prefix}/documents/{document}/preview` with its existing authenticated session. The route runs the configured middleware and checks the same document scope and view policy as draft reads. It renders the draft in a sandboxed iframe and sends private, no-store and noindex headers. Preview is available in standalone Community and the optional Filament host.

## Publication lifecycle

Run the Community migrations to add `pa_publications` and the active and previous artifact pointers. The scoped document repository publishes an explicitly selected revision and stores its HTML, CSS, effective design settings, resolved image dependencies and renderer version. The host must authorize the document operation and pass the version that it authorized.

Unpublishing clears the active pointers. Rollback reactivates the previous artifact without rendering again, and installation settings changes affect only newly generated artifacts. Publication stores the fragment and stylesheet separately so the eventual HTTP response can supply its own CSP nonce. The public renderer assembles those bytes for the host response.

### Publication cache

The scoped publication reader can cache HTML and CSS from a stored artifact. The first successful selection per document and scope in a public request uses the primary database. The cache is optional and store errors fall back to the database.

Set `pageassembly.publication_cache.enabled` to `true` to opt in. Set `store` to a Laravel cache store name or leave it `null` to use the default. Set `ttl` in seconds, with a default of 3,600. A non-positive TTL bypasses caching. Use a unique and stable `namespace` for installations sharing a backend. The default namespace uses the application's key, and caching is bypassed if the namespace is unavailable. Use the same namespace across nodes of one installation. Treat store contents as trusted application data.

Published content keeps the settings and image URLs selected at publication time. Draft and authenticated preview rendering bypass this cache. Prior payloads can be reused after rollback and expire according to the configured TTL.

## Render a published document in Laravel

Install Community, run `php artisan migrate`, and activate a saved revision through the authorized publication workflow. Public delivery requires Blade and PHP. It works with the editor and document API disabled and requires no Filament, Livewire, Vue or Node installation. Define your own route and select the document through your application's own records or configuration.

For a fixed guest page, set `site.about_document` and `site.about_owner` in your host configuration to the exact document UUID and owner identifier you intend to expose. This standalone Laravel example renders that one configured publication.

```php
// routes/web.php
use Illuminate\Support\Facades\Route;
use PageAssembly\PageAssembly\Documents\DocumentScope;
use PageAssembly\PageAssembly\Rendering\PublishedRenderer;

Route::get('/about', function (PublishedRenderer $publications) {
    $id = strtolower(config()->string('site.about_document', ''));
    $owner = config()->string('site.about_owner', '');
    abort_if($id === '' || $owner === '', 404);

    $scope = new DocumentScope(owner: $owner, author: 'public-site');
    $content = $publications->render(
        $scope,
        $id,
        fn (DocumentScope $candidate, string $uuid): bool => $candidate === $scope && $uuid === $id,
    );
    abort_if($content === null, 404);

    $nonce = base64_encode(random_bytes(18));

    return response()->view('site.about', [
        'content' => $content,
        'styles' => $publications->styles($nonce),
    ])->header('Content-Security-Policy', "default-src 'none'; style-src 'nonce-{$nonce}'; img-src 'self'");
});
```

```blade
{{-- resources/views/site/about.blade.php --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>About</title>
    {{ $styles }}
</head>
<body>
    <main>{{ $content }}</main>
</body>
</html>
```

For tenant-aware delivery, resolve the tenant from trusted host routing or middleware, query the host's page mapping within that tenant, and construct `DocumentScope` from the mapping's owner and resolved tenant. When `pageassembly.tenancy` is enabled, supply the tenant on every render. The author field is required by the shared scope value object but plays no role in public reads. The authorization closure receives the scope and normalized lowercase UUID before PageAssembly looks up a publication. Apply your guest visibility rule or user policy to that exact selection. A document UUID or slug supplied by a visitor grants no authority, and editor access policies are separate from host public access decisions.

### Compose a page in Blade

Pass `DocumentScope`, the selected document UUID and the host authorization closure as view data. Laravel evaluates the child section before it renders an inherited layout, so the layout can emit the collected styles in its head.

```blade
{{-- A host page --}}
@extends('layouts.site')

@section('content')
    <x-pageassembly::published :scope="$scope" :document-id="$heroId" :allows="$allows" />
    <x-pageassembly::published :scope="$scope" :document-id="$detailsId" :allows="$allows">
        <p>Details are currently unavailable.</p>
    </x-pageassembly::published>
@endsection
```

```blade
{{-- In the host layout --}}
@inject('publications', 'PageAssembly\PageAssembly\Rendering\PublishedRenderer')

<head>
    {{-- Other host head content --}}
    {{ $publications->styles($nonce ?? null) }}
</head>
<body>
    @yield('content')
</body>
```

Render all fragments before emitting styles. A Blade layout component can emit styles in its head after its slot has been captured. For includes or streaming, collect the fragments in the controller before the head renders. Emit `styles()` once per response. It returns a Blade-safe style tag with the unique stored stylesheet bytes in first-embedding order. `imageUrls()` returns unique stored image URLs in lexical order for optional host-managed resource hints. Image elements remain in every fragment, including repeated embeds. PageAssembly adds no asset loader or network hints. Keep the host layout's CSP image origins aligned with the URLs approved at publication.

A successful `render()` returns an `HtmlString` containing the stored fragment. A malformed UUID, denied access, missing tenant in tenant mode, missing or soft-deleted document, scope mismatch, or absence of an active artifact returns `null`. The component displays its slot in those cases and otherwise displays the fragment. Use the service in a route or controller when the host needs an HTTP status or redirect. For example, check a private-page policy before calling the renderer when your route needs a 403. Database and artifact integrity failures propagate for normal Laravel error handling.

The first successful selection holds one artifact for that document and scope within the current request, so repeated embeds share a stylesheet and remain consistent during a concurrent publish. The host authorization closure still runs on each render. A new request resolves the active pointers again. Resolve the service from the container within each request and keep it out of singleton services. The optional publication cache holds only immutable HTML and CSS. The nonce is supplied to `styles()` at response time and must match the host CSP header. Host HTTP, CDN and full-page caching policies are separate from that cache. If storing complete HTTP responses, apply the host's access checks and lifecycle policy and keep each CSP header paired with its body.

## Widget identifiers and registration

Use `pageassembly:container`, `pageassembly:heading`, `pageassembly:text`, `pageassembly:image` and `pageassembly:button` for Community widgets. Each node supplies its widget's exact integer `widget_version`, independently of the document's `schema_version`. External packages use a lowercase kebab-case namespace they control. Community reserves `pageassembly` and reserves `pageassembly-pro` for future Pro definitions.

A Laravel service provider can receive `PageAssembly\PageAssembly\Widgets\WidgetRegistry` in `boot()` and register a `WidgetDefinition` before the application finishes booting. Definitions declare props, defaults, child policy, controls, a category, an icon, a trusted Blade view and exact widget dependencies. Installed views receive validated props. The editor uses a generic canvas representation for external widgets and displays their trusted Blade output in saved preview. The integration is independent of Filament.

Drafts keep opaque props for qualified but unavailable widget IDs or versions. Publication rejects them. Unqualified development IDs fail validation in both document schema versions. Start with a fresh development database to recreate old drafts with qualified IDs. Previously published artifacts continue to use their original stored HTML and CSS.

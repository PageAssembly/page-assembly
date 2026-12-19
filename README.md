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

[The v1 schema](resources/document/v1.schema.json) supplies structural rules, widget-version defaults and limits to the PHP and [TypeScript](resources/document/document.ts) validators. Use `DocumentSchema::decode()` in PHP or `decodeDocument()` in TypeScript to parse and normalize a JSON draft. The PHP validator returns a `CanonicalDocument` that serializes using the shared v1 shape. Both enforce a 256 KiB UTF-8 payload limit, 500 total nodes, 16 element levels and the shared JSON nesting ceiling. Known leaf widgets reject children. Unknown widget types or versions retain opaque props and remain draft data. Consumers must treat text as text and render only trusted widget implementations.

Schema migration steps act on copies of stored snapshots with explicit source versions. A restore appends a copy and preserves prior revisions. Neither draft writes nor restoration change a published revision pointer. Publication and the editor integration are separate milestones.

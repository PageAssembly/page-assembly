<?php

declare(strict_types=1);

namespace PageAssembly\PageAssembly\Http;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use JsonException;
use PageAssembly\PageAssembly\Documents\Document;
use PageAssembly\PageAssembly\Documents\DocumentMetadata;
use PageAssembly\PageAssembly\Documents\DocumentRepository;
use PageAssembly\PageAssembly\Documents\DocumentSchema;
use PageAssembly\PageAssembly\Documents\DocumentScope;
use PageAssembly\PageAssembly\Documents\InvalidDocument;
use PageAssembly\PageAssembly\Documents\ScopeResolver;
use PageAssembly\PageAssembly\Documents\StaleDocument;
use PageAssembly\PageAssembly\Rendering\BladeRenderer;
use PageAssembly\PageAssembly\Rendering\RenderContext;
use PageAssembly\PageAssembly\Styles\StyleCompiler;
use PageAssembly\PageAssembly\Styles\StyleDefaults;
use PageAssembly\PageAssembly\Widgets\WidgetRegistry;
use stdClass;

final readonly class DocumentController
{
    public function __construct(
        private DocumentRepository $documents,
        private DocumentSchema $schema,
        private ScopeResolver $scopeResolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        Gate::authorize('viewAny', [Document::class, $scope]);

        return DocumentResource::collection($this->documents->listDocuments($scope))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $document): JsonResponse
    {
        $scope = $this->scope($request);
        $model = $this->authorized($scope, $document, 'view');

        return $this->document($scope, $model);
    }

    public function edit(Request $request, string $document, WidgetRegistry $widgets): Response
    {
        $scope = $this->scope($request);
        $model = $this->authorized($scope, $document, 'view');
        Gate::authorize('update', [$model, $scope]);

        $actor = ($request->getUserResolver())();
        abort_unless($actor instanceof Authenticatable, 401);

        return response()->view('pageassembly::editor', [
            'document' => $model->id,
            'widgets' => $widgets->editorMetadata(),
            'appearance' => EditorAppearance::configured($actor, $scope),
            'styleDefaults' => StyleDefaults::configured($this->schema),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'self'; object-src 'none'; base-uri 'none'; frame-src 'self'; frame-ancestors 'self'; form-action 'none'",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request, string $document, BladeRenderer $renderer, StyleCompiler $styles): Response
    {
        $scope = $this->scope($request);
        $model = $this->authorized($scope, $document, 'view');
        $draft = $this->documents->readSnapshot($this->documents->draft($scope, $model));
        $nonce = base64_encode(random_bytes(18));

        $rendered = $renderer->render($draft, new RenderContext(styleNonce: $nonce));

        return response()->view('pageassembly::preview', [
            'content' => new HtmlString($rendered->markup),
            'styles' => $rendered->stylesheet,
            'nonce' => $nonce,
            'breakpoints' => $styles->breakpointWidths($draft, StyleDefaults::configured($this->schema)),
        ])->header('Content-Security-Policy', DraftPreviewHeaders::policy($nonce));
    }

    public function create(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        Gate::authorize('create', [Document::class, $scope]);

        return $this->modify(function () use ($request, $scope): JsonResponse {
            $metadata = $this->metadata($request);

            return $this->document($scope, $this->documents->create($scope, $metadata), 201);
        });
    }

    public function duplicate(Request $request, string $document): JsonResponse
    {
        $scope = $this->scope($request);
        $model = $this->authorized($scope, $document, 'view');
        Gate::authorize('create', [Document::class, $scope]);

        return $this->modify(function () use ($request, $scope, $model): JsonResponse {
            $metadata = $this->metadata($request);

            return $this->document($scope, $this->documents->duplicate($scope, $model, $metadata), 201);
        });
    }

    public function update(Request $request, string $document): JsonResponse
    {
        $scope = $this->scope($request);
        $authorized = $this->authorized($scope, $document, 'update');

        return $this->modify(function () use ($request, $scope, $authorized): JsonResponse {
            $metadata = $this->metadata($request);
            $model = $this->documents->update($scope, $authorized->id, $this->version($request, $authorized), $metadata);

            return $this->document($scope, $model);
        });
    }

    public function delete(Request $request, string $document): Response|JsonResponse
    {
        $scope = $this->scope($request);
        $authorized = $this->authorized($scope, $document, 'delete');

        return $this->modify(function () use ($request, $scope, $authorized): Response {
            $this->documents->delete($scope, $authorized->id, $this->version($request, $authorized));

            return response()->noContent();
        });
    }

    public function saveDraft(Request $request, string $document): JsonResponse
    {
        $scope = $this->scope($request);
        $authorized = $this->authorized($scope, $document, 'update');

        return $this->modify(function () use ($request, $scope, $authorized): JsonResponse {
            $version = $this->version($request, $authorized);
            $tree = $this->schema->decode($this->json($request));
            $model = $this->documents->save($scope, $authorized->id, $version, $tree);

            return $this->document($scope, $model);
        });
    }

    public function revisions(Request $request, string $document): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorized($scope, $document, 'view');

        return RevisionResource::collection($this->documents->listRevisions($scope, $document))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function revision(Request $request, string $document, string $revision): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorized($scope, $document, 'view');
        $model = $this->documents->revision($scope, $document, $revision);

        return response()->json(['data' => [
            ...(new RevisionResource($model))->resolve(), 'snapshot' => $this->documents->readSnapshot($model),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function restore(Request $request, string $document, string $revision): JsonResponse
    {
        $scope = $this->scope($request);
        $authorized = $this->authorized($scope, $document, 'update');

        return $this->modify(function () use ($request, $scope, $authorized, $revision): JsonResponse {
            $model = $this->documents->restore($scope, $authorized->id, $this->version($request, $authorized), $revision);

            return $this->document($scope, $model);
        });
    }

    private function scope(Request $request): DocumentScope
    {
        $actor = ($request->getUserResolver())();
        abort_unless($actor instanceof Authenticatable, 401);
        $scope = $this->scopeResolver->resolve($actor, $request);
        abort_if($scope === null || (config()->boolean('pageassembly.tenancy') && $scope->tenant === null), 403);

        return $scope;
    }

    private function authorized(DocumentScope $scope, string $id, string $ability): Document
    {
        $model = $this->documents->find($scope, $id);
        Gate::authorize($ability, [$model, $scope]);

        return $model;
    }

    private function document(DocumentScope $scope, Document $model, int $status = 200): JsonResponse
    {
        $draft = $this->documents->draft($scope, $model);

        return response()->json([
            'data' => [...(new DocumentResource($model))->resolve(), 'draft' => $this->documents->readSnapshot($draft)],
        ], $status)->setEtag((string) $model->lock_version)->header('Cache-Control', 'private, no-store');
    }

    private function json(Request $request): string
    {
        abort_unless($request->isJson(), 415);
        $json = $request->getContent();
        if (strlen($json) > $this->schema->limits()['bytes']) {
            throw new InvalidDocument('/', 'payload_limit');
        }

        return $json;
    }

    private function metadata(Request $request): DocumentMetadata
    {
        try {
            $data = json_decode($this->json($request), depth: $this->schema->limits()['jsonDepth'], flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidDocument('/', 'invalid_json');
        }

        if (! $data instanceof stdClass) {
            throw new InvalidDocument('/', 'type');
        }

        foreach (array_keys(get_object_vars($data)) as $field) {
            if ($field !== 'slug' && $field !== 'locale') {
                $pointer = str_replace(['~', '/'], ['~0', '~1'], (string) $field);
                throw new InvalidDocument('/'.$pointer, 'unknown_field');
            }
        }

        return new DocumentMetadata($data->slug ?? null, $data->locale ?? null);
    }

    private function version(Request $request, Document $authorized): int
    {
        $header = $request->header('If-Match');
        abort_if($header === null, 428, 'A strong If-Match header is required.');
        abort_unless(preg_match('/\A"([1-9][0-9]{0,15})"\z/', $header, $match) === 1
            && (int) $match[1] < 9007199254740991, 400, 'Invalid If-Match document version.');

        $version = (int) $match[1];
        if ($authorized->lock_version !== $version) {
            throw new StaleDocument;
        }

        return $version;
    }

    /**
     * @template T of Response|JsonResponse
     *
     * @param  callable(): T  $operation
     * @return T|JsonResponse
     */
    private function modify(callable $operation): Response|JsonResponse
    {
        try {
            return $operation();
        } catch (InvalidDocument $error) {
            return response()->json(['errors' => [['path' => $error->path, 'code' => $error->reason]]],
                $error->reason === 'payload_limit' ? 413 : 422);
        } catch (StaleDocument) {
            return response()->json(['errors' => [['path' => '/', 'code' => 'stale_document']]], 412);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['errors' => [['path' => '/slug', 'code' => 'slug_conflict']]], 409);
        }
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDownloadRequest;
use App\Http\Resources\DownloadResource;
use App\Models\Download;
use App\Services\BookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class DownloadController extends Controller
{
    public function __construct(
        private readonly BookService $bookService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $downloads = Download::query()
            ->where('user_id', $request->user()->id)
            ->with(['book.categories:id,name,slug'])
            ->latest('downloaded_at')
            ->paginate(20);

        return DownloadResource::collection($downloads);
    }

    public function store(StoreDownloadRequest $request): JsonResponse
    {
        $book = $this->bookService->findActiveBook((int) $request->validated('book_id'));
        $download = $this->bookService->recordDownload($request->user(), $book);
        $download->load('book.categories:id,name,slug');

        return (new DownloadResource($download))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $download = Download::query()->findOrFail($id);

        if ($download->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Forbidden.',
            ], Response::HTTP_FORBIDDEN);
        }

        $download->delete();

        return response()->json([
            'message' => 'Download history deleted.',
        ], Response::HTTP_OK);
    }
}

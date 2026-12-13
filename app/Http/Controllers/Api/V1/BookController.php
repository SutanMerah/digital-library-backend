<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookResource;
use App\Services\BookService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookController extends Controller
{
    public function __construct(
        private readonly BookService $bookService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $books = $this->bookService->listCatalog([
            'search' => $request->query('search'),
            'category' => $request->query('category'),
            'per_page' => $request->query('per_page'),
        ]);

        return BookResource::collection($books);
    }

    public function show(int $id): BookResource
    {
        $book = $this->bookService->findActiveBook($id);

        return new BookResource($book);
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $book = $this->bookService->findActiveBook($id);
        $disk = $this->bookService->resolvePdfDisk($book);

        $safeSlug = Str::slug($book->title) ?: 'book';
        $filename = "online_{$book->id}_{$safeSlug}.pdf";

        $response = $this->bookService->streamPdfDownload($book, $filename, $disk);

        if ($user = $request->user()) {
            $this->bookService->recordDownload($user, $book);
        }

        return $response;
    }
}

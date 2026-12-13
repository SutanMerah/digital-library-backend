<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Download;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

class BookService
{
    /**
     * @param  array{search?: ?string, category?: ?string, per_page?: ?int}  $filters
     */
    public function listCatalog(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 15)));
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        $category = isset($filters['category']) ? trim((string) $filters['category']) : '';

        return Book::query()
            ->active()
            ->with('categories:id,name,slug')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $subQuery) use ($search): void {
                    $subQuery
                        ->where('title', 'like', "%{$search}%")
                        ->orWhere('author', 'like', "%{$search}%");
                });
            })
            ->when($category !== '', function (Builder $query) use ($category): void {
                $query->whereHas('categories', function (Builder $catQuery) use ($category): void {
                    if (is_numeric($category)) {
                        $catQuery->where('categories.id', (int) $category);
                    } else {
                        $catQuery->where('categories.slug', $category);
                    }
                });
            })
            ->latest('id')
            ->paginate($perPage);
    }

    public function findActiveBook(int $bookId): Book
    {
        return Book::query()
            ->active()
            ->with('categories:id,name,slug')
            ->findOrFail($bookId);
    }

    public function resolvePdfDisk(Book $book): string
    {
        if (! $book->file_path) {
            throw new NotFoundHttpException('PDF file for this book is not available.');
        }

        $primaryDisk = Book::booksDisk();

        try {
            if (Storage::disk($primaryDisk)->exists($book->file_path)) {
                return $primaryDisk;
            }
        } catch (Throwable $e) {
            Log::error('Failed to check PDF availability on primary storage disk.', [
                'book_id' => $book->id,
                'disk' => $primaryDisk,
                'path' => $book->file_path,
                'error' => $e->getMessage(),
            ]);

            throw new ServiceUnavailableHttpException(
                null,
                'Book storage service is temporarily unavailable. Please try again later.',
                $e,
            );
        }

        if ($primaryDisk !== 'local') {
            try {
                if (Storage::disk('local')->exists($book->file_path)) {
                    return 'local';
                }
            } catch (Throwable $e) {
                Log::error('Failed to check PDF availability on local fallback disk.', [
                    'book_id' => $book->id,
                    'disk' => 'local',
                    'path' => $book->file_path,
                    'error' => $e->getMessage(),
                ]);

                throw new ServiceUnavailableHttpException(
                    null,
                    'Book storage service is temporarily unavailable. Please try again later.',
                    $e,
                );
            }
        }

        throw new NotFoundHttpException('PDF file for this book is not available.');
    }

    public function streamPdfDownload(Book $book, string $filename, ?string $resolvedDisk = null): StreamedResponse
    {
        $disk = $resolvedDisk ?? $this->resolvePdfDisk($book);
        $filesystem = Storage::disk($disk);

        $headers = [
            'Content-Type' => 'application/pdf',
        ];

        try {
            $size = $filesystem->size($book->file_path);
            if (is_int($size) && $size > 0) {
                $headers['Content-Length'] = (string) $size;
            }

            return $filesystem->download($book->file_path, $filename, $headers);
        } catch (Throwable $e) {
            Log::error('Failed to prepare PDF download stream from storage.', [
                'book_id' => $book->id,
                'disk' => $disk,
                'path' => $book->file_path,
                'error' => $e->getMessage(),
            ]);

            throw new ServiceUnavailableHttpException(
                null,
                'Book storage service is temporarily unavailable. Please try again later.',
                $e,
            );
        }
    }

    public function recordDownload(User $user, Book $book): Download
    {
        return Download::query()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'downloaded_at' => now(),
        ]);
    }
}

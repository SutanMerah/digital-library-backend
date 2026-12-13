<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class Book extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_INACTIVE = 'inactive';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'author',
        'publisher',
        'description',
        'cover_path',
        'file_path',
        'page_count',
        'publication_year',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'page_count' => 'integer',
            'publication_year' => 'integer',
        ];
    }

    public static function booksDisk(): string
    {
        return (string) config('filesystems.books_disk', 'local');
    }

    public static function coversDisk(): string
    {
        return (string) config('filesystems.covers_disk', 'public');
    }

    public function resolveCoverDisk(): string
    {
        $primaryDisk = self::coversDisk();

        if (! is_string($this->cover_path) || $this->cover_path === '') {
            return $primaryDisk;
        }

        if ($primaryDisk !== 'public' && Storage::disk('public')->exists($this->cover_path)) {
            return 'public';
        }

        return $primaryDisk;
    }

    protected static function deleteFromDiskWithFallback(
        string $path,
        string $primaryDisk,
        string $fallbackDisk,
        ?int $bookId = null,
    ): void {
        $disks = $primaryDisk === $fallbackDisk
            ? [$primaryDisk]
            : [$primaryDisk, $fallbackDisk];

        foreach ($disks as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                }
            } catch (Throwable $e) {
                Log::warning('Failed to delete book file from storage disk.', [
                    'book_id' => $bookId,
                    'disk' => $disk,
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    protected static function booted(): void
    {
        static::updating(function (Book $book): void {
            if ($book->isDirty('cover_path')) {
                $originalCover = $book->getOriginal('cover_path');
                if (is_string($originalCover) && $originalCover !== '') {
                    self::deleteFromDiskWithFallback($originalCover, self::coversDisk(), 'public', $book->id);
                }
            }

            if ($book->isDirty('file_path')) {
                $originalFile = $book->getOriginal('file_path');
                if (is_string($originalFile) && $originalFile !== '') {
                    self::deleteFromDiskWithFallback($originalFile, self::booksDisk(), 'local', $book->id);
                }
            }
        });

        static::deleted(function (Book $book): void {
            if (is_string($book->cover_path) && $book->cover_path !== '') {
                self::deleteFromDiskWithFallback($book->cover_path, self::coversDisk(), 'public', $book->id);
            }

            if (is_string($book->file_path) && $book->file_path !== '') {
                self::deleteFromDiskWithFallback($book->file_path, self::booksDisk(), 'local', $book->id);
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'book_category');
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(Download::class);
    }

    public function getCoverUrlAttribute(): ?string
    {
        if (! $this->cover_path) {
            return null;
        }

        $disk = $this->resolveCoverDisk();

        if ($disk === 'public') {
            return '/storage/'.ltrim($this->cover_path, '/');
        }

        return Storage::disk($disk)->url($this->cover_path);
    }
}

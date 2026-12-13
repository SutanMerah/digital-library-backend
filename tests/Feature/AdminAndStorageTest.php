<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Filament\Panel;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class AdminAndStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_admin_users_can_access_filament_panel(): void
    {
        $panel = Panel::make()->id('admin');

        $admin = User::factory()->admin()->create(['is_active' => true]);
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $normalUser = User::factory()->create(['role' => User::ROLE_USER, 'is_active' => true]);

        $this->assertTrue($admin->canAccessPanel($panel));
        $this->assertFalse($inactiveAdmin->canAccessPanel($panel));
        $this->assertFalse($normalUser->canAccessPanel($panel));

        $this->get('/admin/login')->assertOk();
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/books')->assertOk();
        $this->actingAs($admin)->get('/admin/categories')->assertOk();
        $this->actingAs($admin)->get('/admin/users')->assertOk();
        $this->actingAs($normalUser)->get('/admin')->assertForbidden();
    }

    public function test_deleting_or_replacing_book_files_removes_orphaned_files(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        Storage::disk('public')->put('covers/old-cover.jpg', 'old-cover');
        Storage::disk('public')->put('covers/new-cover.jpg', 'new-cover');
        Storage::disk('local')->put('books/old-book.pdf', 'old-pdf');
        Storage::disk('local')->put('books/new-book.pdf', 'new-pdf');

        $book = Book::factory()->create([
            'cover_path' => 'covers/old-cover.jpg',
            'file_path' => 'books/old-book.pdf',
        ]);

        // Replace files -> old ones should be deleted
        $book->update([
            'cover_path' => 'covers/new-cover.jpg',
            'file_path' => 'books/new-book.pdf',
        ]);

        Storage::disk('public')->assertMissing('covers/old-cover.jpg');
        Storage::disk('local')->assertMissing('books/old-book.pdf');
        Storage::disk('public')->assertExists('covers/new-cover.jpg');
        Storage::disk('local')->assertExists('books/new-book.pdf');

        // Delete book -> current files should be deleted
        $book->delete();

        Storage::disk('public')->assertMissing('covers/new-cover.jpg');
        Storage::disk('local')->assertMissing('books/new-book.pdf');
    }

    public function test_r2_storage_upload_cover_url_fallback_and_cleanup(): void
    {
        config([
            'filesystems.books_disk' => 'r2_books',
            'filesystems.covers_disk' => 'r2_covers',
            'filesystems.disks.r2_covers.url' => 'https://covers.example.r2.dev',
        ]);

        Storage::fake('r2_books');
        Storage::fake('r2_covers', ['url' => 'https://covers.example.r2.dev']);
        Storage::fake('local');
        Storage::fake('public');

        // Simulate upload of PDF to r2_books and cover to r2_covers
        $uploadedPdfPath = UploadedFile::fake()
            ->createWithContent('book.pdf', "%PDF-1.4\n%R2 book")
            ->store('books', Book::booksDisk());
        $uploadedCoverPath = UploadedFile::fake()
            ->image('cover.jpg')
            ->store('covers', Book::coversDisk());

        Storage::disk('r2_books')->assertExists($uploadedPdfPath);
        Storage::disk('r2_covers')->assertExists($uploadedCoverPath);

        $r2Book = Book::factory()->create([
            'cover_path' => $uploadedCoverPath,
            'file_path' => $uploadedPdfPath,
        ]);

        // Cover URL should resolve via r2_covers disk public URL
        $this->assertSame('https://covers.example.r2.dev/'.$uploadedCoverPath, $r2Book->cover_url);

        // Legacy book whose cover still lives on local public disk should fall back cleanly
        Storage::disk('public')->put('covers/legacy-cover.jpg', 'legacy-cover');
        Storage::disk('local')->put('books/legacy-book.pdf', 'legacy-pdf');

        $legacyBook = Book::factory()->create([
            'cover_path' => 'covers/legacy-cover.jpg',
            'file_path' => 'books/legacy-book.pdf',
        ]);

        $this->assertSame('/storage/covers/legacy-cover.jpg', $legacyBook->cover_url);

        // Updating R2 book should delete old R2 files without affecting legacy local files
        $replacementPdfPath = UploadedFile::fake()
            ->createWithContent('book-v2.pdf', "%PDF-1.4\n%R2 book v2")
            ->store('books', Book::booksDisk());
        $replacementCoverPath = UploadedFile::fake()
            ->image('cover-v2.jpg')
            ->store('covers', Book::coversDisk());

        $r2Book->update([
            'cover_path' => $replacementCoverPath,
            'file_path' => $replacementPdfPath,
        ]);

        Storage::disk('r2_books')->assertMissing($uploadedPdfPath);
        Storage::disk('r2_covers')->assertMissing($uploadedCoverPath);
        Storage::disk('r2_books')->assertExists($replacementPdfPath);
        Storage::disk('r2_covers')->assertExists($replacementCoverPath);
        Storage::disk('public')->assertExists('covers/legacy-cover.jpg');
        Storage::disk('local')->assertExists('books/legacy-book.pdf');

        // Deleting R2 book removes its R2 files; deleting legacy book removes its local files
        $r2Book->delete();
        Storage::disk('r2_books')->assertMissing($replacementPdfPath);
        Storage::disk('r2_covers')->assertMissing($replacementCoverPath);

        $legacyBook->delete();
        Storage::disk('public')->assertMissing('covers/legacy-cover.jpg');
        Storage::disk('local')->assertMissing('books/legacy-book.pdf');
    }

    public function test_updating_and_deleting_book_handles_r2_storage_failure_gracefully_with_warning_log(): void
    {
        config([
            'filesystems.books_disk' => 'r2_books',
            'filesystems.covers_disk' => 'r2_covers',
        ]);

        Storage::fake('local');
        Storage::fake('public');

        $failingBooksDisk = Mockery::mock(Filesystem::class);
        $failingBooksDisk->shouldReceive('exists')
            ->andThrow(new RuntimeException('Simulated R2 books outage'));

        $failingCoversDisk = Mockery::mock(Filesystem::class);
        $failingCoversDisk->shouldReceive('exists')
            ->andThrow(new RuntimeException('Simulated R2 covers outage'));

        Storage::set('r2_books', $failingBooksDisk);
        Storage::set('r2_covers', $failingCoversDisk);

        Log::spy();

        $book = Book::factory()->create([
            'cover_path' => 'covers/r2-old.jpg',
            'file_path' => 'books/r2-old.pdf',
        ]);

        // Update should succeed even when R2 deletion check throws
        $book->update([
            'cover_path' => 'covers/r2-new.jpg',
            'file_path' => 'books/r2-new.pdf',
        ]);

        $this->assertSame('covers/r2-new.jpg', $book->fresh()->cover_path);
        $this->assertSame('books/r2-new.pdf', $book->fresh()->file_path);

        // Delete should also succeed without unhandled exception
        $bookId = $book->id;
        $book->delete();

        $this->assertDatabaseMissing('books', ['id' => $bookId]);

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context) use ($bookId): bool {
                return $message === 'Failed to delete book file from storage disk.'
                    && ($context['book_id'] ?? null) === $bookId
                    && in_array($context['disk'] ?? null, ['r2_books', 'r2_covers'], true)
                    && isset($context['path'], $context['error']);
            })
            ->atLeast()
            ->times(4);
    }
}

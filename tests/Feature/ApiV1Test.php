<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Category;
use App\Models\Download;
use App\Models\User;
use App\Services\FirebaseAuthService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    private function mockFirebaseUser(string $uid, string $email, string $name = 'Reader User'): void
    {
        $mock = new class($uid, $email, $name) extends FirebaseAuthService
        {
            public function __construct(
                private readonly string $uid,
                private readonly string $email,
                private readonly string $name,
            ) {}

            protected function verifyIdToken(string $idToken): array
            {
                if ($idToken !== 'valid-token') {
                    throw new AuthenticationException('Invalid or expired Firebase ID token.');
                }

                return [
                    'sub' => $this->uid,
                    'email' => $this->email,
                    'name' => $this->name,
                ];
            }
        };

        $this->app->instance(FirebaseAuthService::class, $mock);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->getJson('/api/v1/books')->assertUnauthorized();
    }

    public function test_invalid_firebase_token_is_rejected(): void
    {
        $this->mockFirebaseUser('uid-123', 'reader@example.com');

        $this->withToken('expired-or-bad-token')
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_valid_firebase_token_auto_provisions_user_with_user_role(): void
    {
        $this->mockFirebaseUser('uid-new-1', 'newreader@example.com', 'New Reader');

        $response = $this->withToken('valid-token')
            ->getJson('/api/v1/me');

        $response->assertOk()
            ->assertJsonPath('data.firebase_uid', 'uid-new-1')
            ->assertJsonPath('data.email', 'newreader@example.com')
            ->assertJsonPath('data.name', 'New Reader')
            ->assertJsonPath('data.role', User::ROLE_USER)
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('users', [
            'firebase_uid' => 'uid-new-1',
            'email' => 'newreader@example.com',
            'role' => User::ROLE_USER,
        ]);
    }

    public function test_deactivated_user_is_blocked_with_forbidden(): void
    {
        User::factory()->inactive()->create([
            'firebase_uid' => 'uid-disabled',
            'email' => 'disabled@example.com',
        ]);

        $this->mockFirebaseUser('uid-disabled', 'disabled@example.com');

        $this->withToken('valid-token')
            ->getJson('/api/v1/books')
            ->assertForbidden();
    }

    public function test_catalog_supports_pagination_search_category_filter_and_hides_inactive_books(): void
    {
        $this->mockFirebaseUser('uid-reader', 'reader@example.com');

        $philosophy = Category::factory()->create(['name' => 'Filsafat', 'slug' => 'filsafat']);
        $tech = Category::factory()->create(['name' => 'Teknologi', 'slug' => 'teknologi']);

        $activeMatching = Book::factory()->create([
            'title' => 'Pengantar Filsafat Ilmu',
            'author' => 'Ahmad Tafsir',
            'status' => Book::STATUS_ACTIVE,
        ]);
        $activeMatching->categories()->attach($philosophy->id);

        $otherActive = Book::factory()->create([
            'title' => 'Clean Architecture',
            'author' => 'Robert Martin',
            'status' => Book::STATUS_ACTIVE,
        ]);
        $otherActive->categories()->attach($tech->id);

        Book::factory()->inactive()->create([
            'title' => 'Filsafat Tersembunyi',
            'author' => 'Penulis Lain',
        ]);

        // Search by title/author
        $this->withToken('valid-token')
            ->getJson('/api/v1/books?search=Filsafat&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeMatching->id)
            ->assertJsonPath('meta.total', 1);

        // Filter by category slug
        $this->withToken('valid-token')
            ->getJson('/api/v1/books?category=teknologi')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $otherActive->id);

        // Categories endpoint
        $this->withToken('valid-token')
            ->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_user_can_download_active_book_and_manage_own_download_history(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('books/sample.pdf', "%PDF-1.4\n%Sample PDF content");

        $this->mockFirebaseUser('uid-dl', 'downloader@example.com');

        $book = Book::factory()->create([
            'title' => 'Sistem Digital',
            'file_path' => 'books/sample.pdf',
            'status' => Book::STATUS_ACTIVE,
        ]);

        // Download file directly
        $pdfContent = "%PDF-1.4\n%Sample PDF content";
        Storage::disk('local')->put('books/sample.pdf', $pdfContent);

        $downloadResponse = $this->withToken('valid-token')
            ->get("/api/v1/books/{$book->id}/download");

        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('content-type', 'application/pdf');
        $downloadResponse->assertHeader('content-length', (string) strlen($pdfContent));
        $this->assertSame($pdfContent, $downloadResponse->streamedContent());

        // Record explicit download & list history
        $createResponse = $this->withToken('valid-token')
            ->postJson('/api/v1/downloads', ['book_id' => $book->id])
            ->assertCreated()
            ->assertJsonPath('data.book_id', $book->id);

        $downloadId = $createResponse->json('data.id');

        $this->withToken('valid-token')
            ->getJson('/api/v1/downloads')
            ->assertOk();

        // Delete own download record
        $this->withToken('valid-token')
            ->deleteJson("/api/v1/downloads/{$downloadId}")
            ->assertOk();

        // Cannot delete another user's download record
        $otherUser = User::factory()->create();
        $otherDownload = Download::factory()->create([
            'user_id' => $otherUser->id,
            'book_id' => $book->id,
        ]);

        $this->withToken('valid-token')
            ->deleteJson("/api/v1/downloads/{$otherDownload->id}")
            ->assertForbidden();
    }

    public function test_user_can_stream_download_pdf_from_r2_books_and_fallback_to_local(): void
    {
        config([
            'filesystems.books_disk' => 'r2_books',
        ]);

        Storage::fake('r2_books');
        Storage::fake('local');

        $r2PdfContent = "%PDF-1.7\n%Cloudflare R2 streamed PDF payload";
        $legacyPdfContent = "%PDF-1.4\n%Legacy local PDF payload";

        Storage::disk('r2_books')->put('books/r2-book.pdf', $r2PdfContent);
        Storage::disk('local')->put('books/legacy-book.pdf', $legacyPdfContent);

        $this->mockFirebaseUser('uid-r2', 'r2reader@example.com');

        $r2Book = Book::factory()->create([
            'title' => 'Cloud Architecture',
            'file_path' => 'books/r2-book.pdf',
            'status' => Book::STATUS_ACTIVE,
        ]);

        $legacyBook = Book::factory()->create([
            'title' => 'Legacy Handbook',
            'file_path' => 'books/legacy-book.pdf',
            'status' => Book::STATUS_ACTIVE,
        ]);

        $r2Response = $this->withToken('valid-token')
            ->get("/api/v1/books/{$r2Book->id}/download");

        $r2Response->assertOk();
        $r2Response->assertHeader('content-type', 'application/pdf');
        $r2Response->assertHeader('content-length', (string) strlen($r2PdfContent));
        $this->assertSame($r2PdfContent, $r2Response->streamedContent());

        $legacyResponse = $this->withToken('valid-token')
            ->get("/api/v1/books/{$legacyBook->id}/download");

        $legacyResponse->assertOk();
        $legacyResponse->assertHeader('content-type', 'application/pdf');
        $legacyResponse->assertHeader('content-length', (string) strlen($legacyPdfContent));
        $this->assertSame($legacyPdfContent, $legacyResponse->streamedContent());
    }

    public function test_download_returns_404_and_does_not_record_history_when_pdf_file_is_missing(): void
    {
        Storage::fake('local');

        $this->mockFirebaseUser('uid-missing', 'missing@example.com');

        $book = Book::factory()->create([
            'title' => 'Missing PDF Book',
            'file_path' => 'books/does-not-exist.pdf',
            'status' => Book::STATUS_ACTIVE,
        ]);

        $this->withToken('valid-token')
            ->getJson("/api/v1/books/{$book->id}/download")
            ->assertNotFound();

        $this->assertDatabaseCount('downloads', 0);
    }

    public function test_download_returns_503_and_does_not_record_history_when_r2_storage_fails(): void
    {
        config([
            'filesystems.books_disk' => 'r2_books',
        ]);

        Storage::fake('local');
        Storage::disk('local')->put('books/outage.pdf', "%PDF-1.4\n%Should not silently mask R2 outage");

        $failingDisk = Mockery::mock(Filesystem::class);
        $failingDisk->shouldReceive('exists')
            ->once()
            ->with('books/outage.pdf')
            ->andThrow(new RuntimeException('Simulated R2 connection timeout'));

        Storage::set('r2_books', $failingDisk);

        $this->mockFirebaseUser('uid-outage', 'outage@example.com');

        $book = Book::factory()->create([
            'title' => 'Outage Test Book',
            'file_path' => 'books/outage.pdf',
            'status' => Book::STATUS_ACTIVE,
        ]);

        $this->withToken('valid-token')
            ->getJson("/api/v1/books/{$book->id}/download")
            ->assertStatus(503)
            ->assertJsonPath('message', 'Book storage service is temporarily unavailable. Please try again later.');

        $this->assertDatabaseCount('downloads', 0);
    }
}

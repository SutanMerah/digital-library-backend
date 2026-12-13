<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Download;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Download>
 */
class DownloadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'downloaded_at' => now(),
        ];
    }
}

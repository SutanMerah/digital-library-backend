<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Book
 */
class BookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'publisher' => $this->publisher,
            'description' => $this->description,
            'cover_url' => $this->cover_url,
            'page_count' => $this->page_count,
            'publication_year' => $this->publication_year,
            'categories' => $this->whenLoaded(
                'categories',
                fn () => $this->categories->pluck('name')->values()->all(),
                []
            ),
        ];
    }
}

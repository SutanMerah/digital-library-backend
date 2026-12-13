<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Book;
use App\Models\Category;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $categories = Category::query()
            ->withCount([
                'books' => fn ($query) => $query->where('books.status', Book::STATUS_ACTIVE),
            ])
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }
}

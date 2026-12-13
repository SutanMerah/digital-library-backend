<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Book;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDownloadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'book_id' => [
                'required',
                'integer',
                Rule::exists('books', 'id')->where(
                    fn ($query) => $query->where('status', Book::STATUS_ACTIVE)
                ),
            ],
        ];
    }
}

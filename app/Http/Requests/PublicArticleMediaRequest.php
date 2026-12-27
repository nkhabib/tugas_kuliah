<?php

namespace App\Http\Requests;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class PublicArticleMediaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to view an inline image embedded in a published article.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Merge route parameters so the filename is validated cleanly.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'filename' => (string) $this->route('filename', ''),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'filename' => ['required', 'string', 'regex:'.Article::INLINE_FILENAME_PATTERN],
        ];
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ArticleCoverRequest extends FormRequest
{
    /**
     * Authorize cover image viewing using the centralized ArticlePolicy.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $article = $this->route('article');

        if ($user === null || ! $article instanceof Article) {
            return false;
        }

        return Gate::forUser($user)->allows('view', $article);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}

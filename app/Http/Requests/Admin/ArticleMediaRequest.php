<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserPermission;
use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class ArticleMediaRequest extends FormRequest
{
    /**
     * Determine whether the authenticated user may view protected article media.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can(UserPermission::ViewArticles->value)
            || $user->can(UserPermission::CreateArticles->value)
            || $user->can(UserPermission::EditArticles->value)
            || $user->can(UserPermission::PublishArticles->value);
    }

    /**
     * Include the route parameter in validation data.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return [
            'filename' => $this->route('filename'),
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'filename' => ['required', 'string', 'regex:'.Article::INLINE_FILENAME_PATTERN],
        ];
    }
}

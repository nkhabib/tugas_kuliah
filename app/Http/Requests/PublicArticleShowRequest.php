<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublicArticleShowRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to view a published public article.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Merge route parameters so they are validated cleanly alongside query inputs.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => (string) $this->route('slug', ''),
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
            'slug' => ['required', 'string', 'max:220', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PublicArticleCoverRequest extends FormRequest
{
    /**
     * Public cover route performs publication checks in the controller to return 404 consistently.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'v' => ['nullable', 'string', 'max:32'],
        ];
    }
}

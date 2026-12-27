<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AdAssetRequest extends FormRequest
{
    /**
     * Allow public access to stream active advertisement banners.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validate optional version cache-buster query string.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'v' => ['nullable', 'string', 'max:32'],
        ];
    }
}

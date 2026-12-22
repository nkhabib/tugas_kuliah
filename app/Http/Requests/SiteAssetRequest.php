<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to view public site assets.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Include the route parameter in validation data.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return array_merge($this->all(), [
            'asset' => $this->route('asset'),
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
            'asset' => ['required', 'string', Rule::in(['logo', 'logo_dark', 'icon'])],
            'v' => ['nullable', 'string', 'max:32'],
        ];
    }
}

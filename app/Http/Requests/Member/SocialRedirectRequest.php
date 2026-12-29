<?php

namespace App\Http\Requests\Member;

use App\Enums\SocialProvider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SocialRedirectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Include the route provider parameter for strict FormRequest validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'provider' => strtolower((string) $this->route('provider', '')),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::in(SocialProvider::values())],
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AdClickRequest extends FormRequest
{
    /**
     * Allow public visitors to follow live advertisement links.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * No request parameters are required for click redirection.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}

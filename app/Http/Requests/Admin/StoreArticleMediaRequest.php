<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserPermission;
use Illuminate\Foundation\Http\FormRequest;

class StoreArticleMediaRequest extends FormRequest
{
    /**
     * Authorize uploading inline article images for users who can create or edit articles.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can(UserPermission::CreateArticles->value)
            || $user->can(UserPermission::EditArticles->value);
    }

    /**
     * Get the validation rules that apply to the upload request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'upload' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ];
    }

    /**
     * Indonesian validation messages returned cleanly to the CKEditor upload adapter.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'upload.required' => 'Pilih berkas gambar terlebih dahulu.',
            'upload.image' => 'Berkas harus berupa gambar yang valid.',
            'upload.mimes' => 'Format gambar harus PNG, JPG, JPEG, atau WEBP (SVG tidak diizinkan).',
            'upload.max' => 'Ukuran gambar maksimal 2 MB.',
        ];
    }
}

<?php

namespace App\Services\Profile;

use App\Models\User;
use Illuminate\Support\Str;

class ProfileServices implements ProfileContract
{
    /**
     * {@inheritDoc}
     */
    public function updateProfile(User $user, array $data): User
    {
        $normalizedEmail = Str::lower(trim($data['email']));

        $user->fill([
            'name' => trim($data['name']),
            'email' => $normalizedEmail,
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $user->refresh();
    }

    /**
     * {@inheritDoc}
     */
    public function updatePassword(User $user, string $password): bool
    {
        return $user->forceFill([
            'password' => $password,
        ])->save();
    }
}

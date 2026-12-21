<?php

namespace App\Services\Profile;

use App\Models\User;
use Illuminate\Support\Str;

class ProfileServices implements ProfileContract
{
    /**
     * {@inheritDoc}
     *
     * Profile attribute changes are logged automatically by the HasActivity trait on User.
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
        $updated = $user->forceFill([
            'password' => $password,
        ])->save();

        if ($updated) {
            activity('profile')
                ->event('password_updated')
                ->performedOn($user)
                ->causedBy($user)
                ->log("Updated password for ':subject.name'.");
        }

        return $updated;
    }
}

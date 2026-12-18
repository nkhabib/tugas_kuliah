<?php

namespace App\Services\Profile;

use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(ProfileServices::class)]
interface ProfileContract
{
    /**
     * Update the authenticated user's profile information.
     *
     * @param  array{name: string, email: string}  $data
     */
    public function updateProfile(User $user, array $data): User;

    /**
     * Update the authenticated user's password.
     */
    public function updatePassword(User $user, string $password): bool;
}

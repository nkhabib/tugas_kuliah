<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Notifications\AdminResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Spatie Permission guard name shared across web session and Sanctum API.
     */
    protected string $guard_name = 'web';

    /**
     * Send the custom professional password reset notification.
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify((new AdminResetPasswordNotification(
            token: $token,
            requestedFromIp: request()?->ip(),
        ))->afterCommit());
    }

    /**
     * Determine whether the user holds at least one web-guard Spatie role or permission for admin panel access.
     */
    public function canAccessAdmin(): bool
    {
        return $this->roles()->where('guard_name', 'web')->exists()
            || $this->permissions()->where('guard_name', 'web')->exists();
    }

    /**
     * Get the primary UserRole enum assigned to this user.
     */
    public function primaryRole(): ?UserRole
    {
        $roleName = $this->getRoleNames()->first();

        return is_string($roleName) ? UserRole::tryFrom($roleName) : null;
    }

    /**
     * Get the human-readable label for the user's primary role.
     */
    public function roleLabel(): ?string
    {
        return $this->primaryRole()?->label() ?? $this->getRoleNames()->first();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}

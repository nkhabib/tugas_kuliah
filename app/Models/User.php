<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Notifications\AdminResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasActivity, HasApiTokens, HasFactory, HasRoles, Notifiable;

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
     * Get the articles authored by this user.
     *
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'author_id');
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
     * Determine whether the user holds the Super Admin role on the web guard.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(UserRole::SuperAdmin->value);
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
     * Configure automatic Spatie activity logging for user model events.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('users')
            ->logOnly(['name', 'email', 'email_verified_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => "Created user ':subject.name'.",
                'updated' => "Updated user ':subject.name'.",
                'deleted' => "Deleted user ':subject.name'.",
                default => "User ':subject.name' {$eventName}.",
            });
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

<?php

namespace App\Models;

use App\Notifications\MemberVerifyEmailNotification;
use Database\Factories\MemberFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'name',
    'email',
    'email_verified_at',
    'password',
    'avatar_url',
    'sso_provider',
    'sso_subject',
    'is_active',
])]
#[Hidden(['password', 'remember_token'])]
class Member extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    /** @use HasFactory<MemberFactory> */
    use HasActivity, HasApiTokens, HasFactory, MustVerifyEmailTrait, Notifiable;

    /**
     * Send the queued member email verification notification.
     */
    public function sendEmailVerificationNotification(): void
    {
        if ($this->email === null || trim($this->email) === '') {
            return;
        }

        $this->notify((new MemberVerifyEmailNotification(
            requestedFromIp: request()?->ip(),
        ))->afterCommit());
    }

    /**
     * Get the email address that should be used for verification.
     */
    public function getEmailForVerification(): string
    {
        return (string) ($this->email ?? '');
    }

    /**
     * Get the linked social OAuth accounts belonging to this member.
     *
     * @return HasMany<MemberSocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(MemberSocialAccount::class);
    }

    /**
     * Configure automatic Spatie activity logging for member model events.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('members')
            ->logOnly(['name', 'email', 'email_verified_at', 'sso_provider', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->setDescriptionForEvent(fn (string $eventName): string => match ($eventName) {
                'created' => "Created member ':subject.name'.",
                'updated' => "Updated member ':subject.name'.",
                'deleted' => "Deleted member ':subject.name'.",
                default => "Member ':subject.name' {$eventName}.",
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
            'is_active' => 'boolean',
        ];
    }
}

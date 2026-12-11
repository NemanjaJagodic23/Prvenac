<?php

namespace App\Models;

use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail, HasLocalePreference
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'is_admin'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password'          => 'hashed',
            'is_admin'          => 'boolean',
            'blocked_at'        => 'datetime',
        ];
    }

    // Language of emails the user does not trigger themselves (e.g. ad approval); null → default (sr)
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    // Email verification and password reset are sent in the language the user just made the request in
    public function sendEmailVerificationNotification(): void
    {
        $this->notify((new VerifyEmail)->locale(app()->getLocale()));
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify((new ResetPassword($token))->locale(app()->getLocale()));
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function ads()
    {
        return $this->hasMany(Ad::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}

<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Mail\ResetPasswordMail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_admin' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * Called by the password broker. Sends our own mail, linking to the SPA page
     * (Laravel's default notification needs a named password.reset route).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $query = http_build_query(['token' => $token, 'email' => $this->email]);

        Mail::to($this->email)->queue(new ResetPasswordMail(
            name: $this->name,
            resetUrl: rtrim(config('app.url'), '/').'/reset-password?'.$query,
            expiresInMinutes: (int) config('auth.passwords.users.expire'),
        ));
    }
}

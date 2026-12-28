<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Email a reset link. The response is identical whether or not the account
     * exists (or was throttled), so it can't be used to discover accounts.
     */
    public function sendLink(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|string|email',
        ]);

        Password::sendResetLink($credentials);

        return response()->json([
            'message' => 'If an account exists for that email, a reset link is on its way.',
        ]);
    }

    /**
     * Set a new password using the emailed token. Existing browser sessions are
     * signed out by Sanctum's AuthenticateSession once the hash changes.
     */
    public function reset(Request $request)
    {
        $credentials = $request->validate([
            'token' => 'required|string',
            'email' => 'required|string|email',
            'password' => 'required|string|min:8|max:255|confirmed',
        ]);

        $status = Password::reset($credentials, function (User $user, string $password) {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            // Same message for an unknown email and a bad token.
            throw ValidationException::withMessages([
                'email' => ['This reset link is invalid or has expired. Please request a new one.'],
            ]);
        }

        return response()->json(['message' => 'Your password has been reset.']);
    }
}

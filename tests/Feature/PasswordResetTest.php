<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function resetPayload(User $user, string $token, array $overrides = []): array
    {
        return array_merge([
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-1',
            'password_confirmation' => 'new-password-1',
        ], $overrides);
    }

    public function test_emailed_link_resets_the_password_once(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'bob+test@example.com']);

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();

        $url = null;
        Mail::assertQueued(ResetPasswordMail::class, function ($mail) use ($user, &$url) {
            $url = $mail->resetUrl;

            return $mail->hasTo($user->email);
        });
        $this->assertSame('/reset-password', parse_url($url, PHP_URL_PATH));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame($user->email, $query['email']);

        $payload = $this->resetPayload($user, $query['token']);
        $this->postJson('/api/reset-password', $payload)->assertOk();
        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));

        // The token is single use.
        $this->postJson('/api/reset-password', $payload)->assertUnprocessable();
    }

    public function test_unknown_email_gets_the_same_response_and_no_mail(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $known = $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])->assertOk();

        $this->assertSame($known->json(), $unknown->json());
        Mail::assertQueuedCount(1);
    }

    public function test_repeat_request_within_a_minute_sends_only_one_mail(): void
    {
        Mail::fake();
        $user = User::factory()->create();

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();

        Mail::assertQueuedCount(1);
    }

    public function test_invalid_expired_or_mismatched_input_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', $this->resetPayload($user, 'wrong'))->assertUnprocessable();
        $this->postJson('/api/reset-password', $this->resetPayload($user, $token, ['password_confirmation' => 'different']))
            ->assertJsonValidationErrors('password');

        $this->travel(61)->minutes();
        $this->postJson('/api/reset-password', $this->resetPayload($user, $token))->assertUnprocessable();

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_reset_signs_out_existing_sessions(): void
    {
        $user = User::factory()->create();
        $spa = ['Referer' => config('app.url')];

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'], $spa)->assertOk();
        $this->getJson('/api/user', $spa)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/reset-password', $this->resetPayload($user, Password::createToken($user)))->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user', $spa)->assertUnauthorized();
    }

    public function test_queued_mail_does_not_expose_the_token(): void
    {
        config(['queue.default' => 'database']);
        $user = User::factory()->create();

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();

        $payload = DB::table('jobs')->sole()->payload;
        $this->assertStringNotContainsString('reset-password?', stripslashes($payload));
    }

    public function test_mail_renders_the_link(): void
    {
        $mail = new ResetPasswordMail('Bob', 'https://example.com/reset-password?token=abc&email=b', 60);

        $mail->assertSeeInHtml('https://example.com/reset-password?token=abc&amp;email=b', false);
        $mail->assertSeeInHtml('60 minutes');
    }
}

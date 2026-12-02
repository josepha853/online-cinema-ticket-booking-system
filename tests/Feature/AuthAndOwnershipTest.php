<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Feedback;
use App\Models\Show;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Mail;
use App\Mail\EmailVerificationOtp;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthAndOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_enforces_password_complexity(): void
    {
        foreach ([
            'lowercase123!',
            'Uppercase!!',
            'Uppercase123',
        ] as $index => $password) {
            $this->postJson('/api/v1/auth/register', [
                'name' => 'Weak Password Customer',
                'email' => "weak-password-{$index}@example.test",
                'password' => $password,
                'password_confirmation' => $password,
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('password');
        }
    }

    public function test_admin_created_by_console_can_sign_in_immediately(): void
    {
        $this->artisan('cinema:create-admin')
            ->expectsQuestion('Administrator name', 'First Administrator')
            ->expectsQuestion('Administrator email', 'first-admin@example.test')
            ->expectsQuestion('Password (at least 8 characters, with an uppercase letter, a number, and a symbol)', 'First-admin-123!')
            ->expectsQuestion('Confirm password', 'First-admin-123!')
            ->assertExitCode(0);

        $admin = User::where('email', 'first-admin@example.test')->firstOrFail();
        $this->assertNotNull($admin->email_verified_at);

        $this->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'First-admin-123!',
        ])->assertOk()
            ->assertJsonPath('data.user.role', User::ROLE_ADMIN);
    }

    public function test_registration_requires_email_otp_verification_before_login(): void
    {
        Mail::fake();

        $registration = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Customer',
            'email' => 'new-customer@example.test',
            'phone' => '0781234567',
            'password' => 'Customer-password-123!',
            'password_confirmation' => 'Customer-password-123!',
            'role' => 'admin',
        ])->assertCreated()
            ->assertJsonMissingPath('data.token');

        Mail::assertSent(EmailVerificationOtp::class);
        $otp = null;
        Mail::sent(EmailVerificationOtp::class, function (EmailVerificationOtp $mail) use (&$otp): bool {
            $otp = $mail->otp;
            return true;
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'new-customer@example.test',
            'password' => 'Customer-password-123!',
        ])->assertForbidden()
            ->assertJsonPath(
                'message',
                'Your account is currently inactive. Please check your email to verify and activate your account.'
            );

        $verification = $this->postJson('/api/v1/auth/verify-email', [
            'email' => 'new-customer@example.test',
            'otp' => $otp,
        ])->assertOk();

        $token = $verification->json('data.token');
        $this->assertNotNull($token);
        $this->assertDatabaseHas('users', [
            'email' => 'new-customer@example.test',
            'role' => User::ROLE_CUSTOMER,
            'status' => 'active',
            'phone' => '0781234567',
        ]);
        $verifiedUser = User::where('email', 'new-customer@example.test')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $verifiedUser->getKey(),
            'action' => 'user.account_activated',
            'target_table' => 'users',
        ]);
        $this->withToken($token)->getJson('/api/v1/auth/user')->assertOk();
    }

    public function test_registration_rejects_phone_numbers_outside_the_allowed_format(): void
    {
        foreach (['078123456', '07812345678', '0721234567', '07912345ab'] as $index => $phone) {
            $this->postJson('/api/v1/auth/register', [
                'name' => 'Phone Validation Customer',
                'email' => "phone-validation-{$index}@example.test",
                'phone' => $phone,
                'password' => 'Customer-password-123!',
                'password_confirmation' => 'Customer-password-123!',
            ])->assertUnprocessable()
                ->assertJsonValidationErrors('phone');
        }
    }

    public function test_registration_rejects_account_when_verification_email_cannot_be_sent(): void
    {
        Mail::shouldReceive('to')
            ->once()
            ->with('undeliverable@example.test')
            ->andThrow(new \RuntimeException('SMTP rejected recipient.'));

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Undeliverable Customer',
            'email' => 'undeliverable@example.test',
            'password' => 'Customer-password-123!',
            'password_confirmation' => 'Customer-password-123!',
        ])->assertServiceUnavailable();

        $this->assertDatabaseMissing('users', [
            'email' => 'undeliverable@example.test',
        ]);
    }

    public function test_email_verification_otp_expires_after_one_hour(): void
    {
        Mail::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'OTP Expiry Customer',
            'email' => 'otp-expiry@example.test',
            'password' => 'Customer-password-123!',
            'password_confirmation' => 'Customer-password-123!',
        ])->assertCreated();

        $otp = null;
        Mail::sent(EmailVerificationOtp::class, function (EmailVerificationOtp $mail) use (&$otp): bool {
            $otp = $mail->otp;
            return true;
        });
        $this->assertNotNull($otp);

        $this->travel(61)->minutes();

        $this->postJson('/api/v1/auth/verify-email', [
            'email' => 'otp-expiry@example.test',
            'otp' => $otp,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('otp');
    }

    public function test_admin_created_accounts_are_inactive_until_the_email_otp_is_verified(): void
    {
        Mail::fake();
        config(['app.env' => 'local']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $token = $admin->createToken('admin')->plainTextToken;

        foreach ([
            User::ROLE_CUSTOMER,
            User::ROLE_STAFF,
            User::ROLE_CINEMA_MANAGER,
        ] as $index => $role) {
            $email = "admin-created-{$index}@example.test";
            $response = $this->withToken($token)->postJson('/api/v1/admin/users', [
                'name' => 'Admin-created account',
                'email' => $email,
                'phone' => '0781234567',
                'role' => $role,
                'password' => 'Admin-created-password-123!',
                'password_confirmation' => 'Admin-created-password-123!',
            ])->assertCreated()
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.status', User::STATUS_INACTIVE)
                ->assertJsonMissingPath('data.verification_link')
                ->assertJsonMissingPath('data.otp');

            $user = User::where('email', $email)->firstOrFail();
            $this->assertNull($user->email_verified_at);
            $sentEmails = Mail::sent(EmailVerificationOtp::class);
            $this->assertCount($index + 1, $sentEmails);
            $otp = $sentEmails->last()->otp;
            $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);

            $this->postJson('/api/v1/auth/login', [
                'email' => $email,
                'password' => 'Admin-created-password-123!',
            ])->assertForbidden();

            $this->postJson('/api/v1/auth/verify-email', [
                'email' => $email,
                'otp' => $otp,
            ])->assertOk();

            $this->assertDatabaseHas('users', [
                'user_id' => $user->getKey(),
                'status' => User::STATUS_ACTIVE,
            ]);
            $this->assertNotNull($user->fresh()->email_verified_at);
            $this->assertDatabaseHas('audit_logs', [
                'user_id' => $user->getKey(),
                'action' => 'user.account_activated',
                'target_table' => 'users',
                'target_id' => (string) $user->getKey(),
            ]);

            $this->assertSame(1, \Illuminate\Support\Facades\DB::table('audit_logs')
                ->where('user_id', $user->getKey())
                ->where('action', 'user.account_activated')
                ->count());
        }
    }

    public function test_expired_admin_otp_can_be_resent_and_used_to_activate_an_account(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create([
            'status' => User::STATUS_INACTIVE,
            'email' => 'expired-verification@example.test',
        ]);

        $this->postJson('/api/v1/auth/resend-otp', [
            'email' => $user->email,
        ])->assertOk();
        $firstOtp = Mail::sent(EmailVerificationOtp::class)->last()->otp;
        $this->travel(61)->minutes();

        $this->postJson('/api/v1/auth/verify-email', [
            'email' => $user->email,
            'otp' => $firstOtp,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('otp');

        $this->postJson('/api/v1/email/resend-verification', [
            'email' => $user->email,
        ])->assertOk()
            ->assertJsonPath('message', 'A new 6-digit OTP was sent.');
        $resendOtp = Mail::sent(EmailVerificationOtp::class)->last()->otp;

        $this->postJson('/api/v1/auth/verify-email', [
            'email' => $user->email,
            'otp' => $resendOtp,
        ])->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame(User::STATUS_ACTIVE, $user->fresh()->status);
    }

    public function test_password_update_checks_the_current_password_and_revokes_other_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'password-owner@example.test',
            'password' => 'Initial-password-123!',
        ]);
        $user->createToken('other-device');

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'password-owner@example.test',
            'password' => 'Initial-password-123!',
        ])->assertOk()
            ->json('data.token');

        $payload = [
            'current_password' => 'Initial-password-123!',
            'password' => 'Updated-password-456!',
            'password_confirmation' => 'Updated-password-456!',
        ];

        $this->withToken($token)->putJson('/api/v1/auth/password', [
            ...$payload,
            'current_password' => 'Incorrect-password-123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->withToken($token)->putJson('/api/v1/auth/password', $payload)
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertInstanceOf(PersonalAccessToken::class, $user->tokens()->first());

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/user')->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'password-owner@example.test',
            'password' => 'Initial-password-123!',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'password-owner@example.test',
            'password' => 'Updated-password-456!',
        ])->assertOk();
    }

    public function test_inactive_accounts_cannot_use_protected_endpoints(): void
    {
        foreach (['inactive', 'suspended'] as $status) {
            $user = User::factory()->create(['status' => $status]);
            $token = $user->createToken("{$status}-account")->plainTextToken;

            $this->withToken($token)->getJson('/api/v1/auth/user')->assertForbidden();
            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'password',
            ])->assertForbidden()
                ->assertJsonPath(
                    'message',
                    'Your account is currently inactive. Please check your email to verify and activate your account.'
                );

            Auth::forgetGuards();
        }
    }

    public function test_forgot_password_does_not_disclose_whether_an_email_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset-owner@example.test']);

        $existing = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => $user->email,
        ])->assertAccepted();
        $missing = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'missing@example.test',
        ])->assertAccepted();

        $this->assertSame($existing->json(), $missing->json());
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_uses_a_valid_token_and_revokes_existing_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-password@example.test',
            'password' => 'Initial-password-123!',
        ]);
        $user->createToken('existing-device');
        $resetToken = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => 'New-reset-password-456!',
            'password_confirmation' => 'New-reset-password-456!',
        ])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'New-reset-password-456!',
        ])->assertOk();
    }

    public function test_users_can_only_view_their_own_booking_ticket_wallet_and_feedback(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $show = Show::query()->firstOrFail();
        $ticketType = $show->ticketTypes()->firstOrFail();

        $booking = $owner->bookings()->create([
            'booking_reference' => 'OWNER-BOOKING-001',
            'show_id' => $show->getKey(),
            'total_amount' => 5000,
            'status' => 'confirmed',
        ]);
        $bookingItem = $booking->items()->create([
            'ticket_type_id' => $ticketType->getKey(),
            'price' => 5000,
            'status' => 'confirmed',
        ]);
        $ticket = $bookingItem->ticket()->create([
            'ticket_code' => 'OWNER-TICKET-001',
            'qr_token' => 'OWNER-QR-001',
            'status' => 'valid',
        ]);
        $wallet = $owner->wallet()->create(['balance' => 5000]);
        $transaction = $wallet->transactions()->create([
            'transaction_type' => 'credit',
            'amount' => 5000,
            'status' => 'completed',
        ]);
        $feedback = Feedback::create([
            'user_id' => $owner->getKey(),
            'show_id' => $show->getKey(),
            'rating' => 5,
            'comment' => 'Great experience.',
            'status' => 'pending',
        ]);

        $this->assertTrue($owner->can('view', $booking));
        $this->assertTrue($owner->can('view', $ticket));
        $this->assertTrue($owner->can('view', $transaction));
        $this->assertTrue($owner->can('view', $feedback));

        $this->assertFalse($otherUser->can('view', $booking));
        $this->assertFalse($otherUser->can('view', $ticket));
        $this->assertFalse($otherUser->can('view', $transaction));
        $this->assertFalse($otherUser->can('view', $feedback));
    }
}

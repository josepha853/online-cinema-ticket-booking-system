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
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthAndOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_customer_and_returns_a_token(): void
    {
        $token = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Customer',
            'email' => 'new-customer@example.test',
            'password' => 'customer-password-123',
            'password_confirmation' => 'customer-password-123',
            'role' => 'admin',
        ])->assertCreated()
            ->assertJsonPath('data.user.role', User::ROLE_CUSTOMER)
            ->assertJsonPath('data.user.status', 'active')
            ->assertJsonMissingPath('data.user.password')
            ->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/user')->assertOk();
    }

    public function test_password_update_checks_the_current_password_and_revokes_other_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'password-owner@example.test',
            'password' => 'initial-password-123',
        ]);
        $user->createToken('other-device');

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'password-owner@example.test',
            'password' => 'initial-password-123',
        ])->assertOk()
            ->json('data.token');

        $payload = [
            'current_password' => 'initial-password-123',
            'password' => 'updated-password-456',
            'password_confirmation' => 'updated-password-456',
        ];

        $this->withToken($token)->putJson('/api/v1/auth/password', [
            ...$payload,
            'current_password' => 'incorrect-password',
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
            'password' => 'initial-password-123',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'password-owner@example.test',
            'password' => 'updated-password-456',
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
            ])->assertUnauthorized();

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
            'password' => 'initial-password-123',
        ]);
        $user->createToken('existing-device');
        $resetToken = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => 'new-reset-password-456',
            'password_confirmation' => 'new-reset-password-456',
        ])->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'new-reset-password-456',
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

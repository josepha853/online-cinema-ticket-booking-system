<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Feedback;
use App\Models\LoyaltyAccount;
use App\Models\Movie;
use App\Models\Notification as CustomerNotification;
use App\Models\Show;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerDashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_can_top_up_wallet_idempotently_and_only_in_simulation_environments(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);

        $this->withHeader('Idempotency-Key', 'wallet-topup-001')
            ->postJson('/api/v1/wallet/top-ups', ['amount' => '1250.50'])
            ->assertCreated()
            ->assertJsonPath('data.balance', '1250.50')
            ->assertJsonPath('data.currency', 'RWF')
            ->assertJsonPath('data.simulated', true);

        $this->withHeader('Idempotency-Key', 'wallet-topup-001')
            ->postJson('/api/v1/wallet/top-ups', ['amount' => '1250.50'])
            ->assertOk()
            ->assertJsonPath('data.balance', '1250.50');

        $this->withHeader('Idempotency-Key', 'wallet-topup-001')
            ->postJson('/api/v1/wallet/top-ups', ['amount' => '1251'])
            ->assertConflict();

        $this->assertEquals(1250.5, (float) Wallet::query()->where('user_id', $customer->getKey())->value('balance'));
        $this->assertSame(1, WalletTransaction::query()->where('transaction_type', 'top_up')->count());
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $customer->getKey(),
            'action' => 'wallet.top_up',
        ]);
    }

    public function test_wallet_top_up_validates_amount_and_is_not_available_in_production(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        Sanctum::actingAs($customer);

        $this->withHeader('Idempotency-Key', 'wallet-topup-002')
            ->postJson('/api/v1/wallet/top-ups', ['amount' => 0])
            ->assertUnprocessable();

        $this->app['env'] = 'production';
        $this->withHeader('Idempotency-Key', 'wallet-topup-003')
            ->postJson('/api/v1/wallet/top-ups', ['amount' => 100])
            ->assertForbidden();
        $this->app['env'] = 'testing';

        $this->assertSame(0, WalletTransaction::query()->count());
    }

    public function test_customers_can_update_their_profile_without_changing_their_role(): void
    {
        $customer = User::factory()->create(['email' => 'profile@example.test']);
        Sanctum::actingAs($customer);

        $this->patchJson('/api/v1/auth/profile', [
            'name' => 'Updated Customer',
            'email' => ' UPDATED@EXAMPLE.TEST ',
            'phone' => '+250788000000',
            'role' => User::ROLE_ADMIN,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Customer')
            ->assertJsonPath('data.email', 'updated@example.test')
            ->assertJsonPath('data.phone', '+250788000000')
            ->assertJsonPath('data.role', User::ROLE_CUSTOMER);

        $this->assertSame(User::ROLE_CUSTOMER, $customer->fresh()->role);
    }

    public function test_customers_can_add_list_and_remove_only_their_own_favorites(): void
    {
        $this->seed();
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $otherCustomer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $movie = Movie::query()->firstOrFail();
        Sanctum::actingAs($customer);

        $favoriteId = $this->postJson('/api/v1/favorites', [
            'movie_id' => $movie->getKey(),
        ])->assertCreated()
            ->assertJsonPath('data.movie.movie_id', $movie->getKey())
            ->json('data.favorite_id');

        $this->postJson('/api/v1/favorites', [
            'movie_id' => $movie->getKey(),
        ])->assertOk()
            ->assertJsonPath('data.favorite_id', $favoriteId);

        $this->getJson('/api/v1/favorites')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        Sanctum::actingAs($otherCustomer);
        $this->deleteJson("/api/v1/favorites/{$movie->getKey()}")->assertOk();
        $this->assertDatabaseHas('favorite_movies', [
            'favorite_id' => $favoriteId,
            'user_id' => $customer->getKey(),
        ]);

        Sanctum::actingAs($customer);
        $this->deleteJson("/api/v1/favorites/{$movie->getKey()}")->assertOk();
        $this->assertDatabaseMissing('favorite_movies', ['favorite_id' => $favoriteId]);
    }

    public function test_loyalty_and_notifications_are_scoped_to_the_authenticated_customer(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $otherCustomer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        LoyaltyAccount::query()->create([
            'user_id' => $customer->getKey(),
            'points_balance' => 135,
        ]);
        $notification = CustomerNotification::query()->create([
            'user_id' => $customer->getKey(),
            'message' => 'Your booking is confirmed.',
            'type' => 'booking_confirmed',
            'is_read' => false,
            'sent_at' => now(),
        ]);
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/loyalty')
            ->assertOk()
            ->assertJsonPath('data.points_balance', 135);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        Sanctum::actingAs($otherCustomer);
        $this->patchJson("/api/v1/notifications/{$notification->getKey()}/read")->assertNotFound();
        $this->getJson('/api/v1/notifications')->assertJsonPath('meta.total', 0);

        Sanctum::actingAs($customer);
        $this->patchJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated_count', 1);
        $this->assertDatabaseHas('notifications', [
            'notification_id' => $notification->getKey(),
            'is_read' => true,
        ]);
    }

    public function test_feedback_requires_a_completed_confirmed_booking_and_can_be_updated(): void
    {
        $this->seed();
        $show = Show::query()->firstOrFail();
        $show->update(['show_date' => now()->subDay()->toDateString()]);
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $otherCustomer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $customer->bookings()->create([
            'booking_reference' => 'REVIEW-BOOKING-001',
            'show_id' => $show->getKey(),
            'total_amount' => 5000,
            'status' => 'confirmed',
        ]);
        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/feedback', [
            'show_id' => $show->getKey(),
            'rating' => 5,
            'comment' => 'Great experience.',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $feedbackId = Feedback::query()->value('feedback_id');
        $this->postJson('/api/v1/feedback', [
            'show_id' => $show->getKey(),
            'rating' => 4,
            'comment' => 'Updated review.',
        ])->assertOk()
            ->assertJsonPath('data.feedback_id', $feedbackId)
            ->assertJsonPath('data.rating', 4);

        Sanctum::actingAs($otherCustomer);
        $this->postJson('/api/v1/feedback', [
            'show_id' => $show->getKey(),
            'rating' => 5,
        ])->assertForbidden();

        $this->assertDatabaseCount('feedback', 1);
    }
}

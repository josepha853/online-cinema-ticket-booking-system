<?php

namespace Tests\Feature;

use App\Models\Show;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_catalog_routes_require_an_admin_token(): void
    {
        $payload = [
            'name' => 'Central Cinema',
            'address' => '1 Main Street',
            'city' => 'Kigali',
        ];

        $this->postJson('/api/v1/admin/theaters', $payload)->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['role' => 'customer']));

        $this->postJson('/api/v1/admin/theaters', $payload)->assertForbidden();
    }

    public function test_public_movie_catalog_filters_future_shows_by_location_and_movie_details(): void
    {
        $this->seed();
        $date = now()->addDay()->toDateString();

        $this->getJson("/api/v1/catalog/movies?city=Kigali&genre=Adventure&language=English&date={$date}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Sample Cinema Feature')
            ->assertJsonPath('data.0.shows.0.auditorium.theater.city', 'Kigali')
            ->assertJsonPath('data.0.shows.0.ticket_types.0.name', 'Standard');

        $this->getJson("/api/v1/catalog/movies?city=Butare&date={$date}")
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);

        $show = Show::query()->firstOrFail();
        $this->getJson("/api/v1/catalog/shows/{$show->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.auditorium.active_layout.layout_data.rows.0.label', 'A');
    }

    public function test_public_catalog_exposes_available_filter_options_and_filters_by_theater_and_showtime(): void
    {
        $this->seed();

        $filters = $this->getJson('/api/v1/catalog/filters')
            ->assertOk()
            ->assertJsonPath('data.cities.0', 'Kigali')
            ->assertJsonPath('data.theaters.0.name', 'Kigali Cinema Demo')
            ->assertJsonPath('data.genres.0', 'Adventure')
            ->assertJsonPath('data.languages.0', 'English')
            ->assertJsonFragment(['17:00']);
        $theaterId = $filters->json('data.theaters.0.theater_id');

        $this->getJson("/api/v1/catalog/movies?theater_id={$theaterId}&time=17%3A00")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data.0.shows')
            ->assertJsonPath('data.0.shows.0.start_time', '17:00:00');
    }

    public function test_admin_can_create_update_list_and_deactivate_a_theater(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->postJson('/api/v1/admin/theaters', [
            'name' => 'Central Cinema',
            'address' => '1 Main Street',
            'city' => 'Kigali',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active');

        $theaterId = $this->getJson('/api/v1/admin/theaters')
            ->assertOk()
            ->json('data.0.theater_id');

        $this->patchJson("/api/v1/admin/theaters/{$theaterId}", [
            'city' => 'Musanze',
        ])->assertOk()
            ->assertJsonPath('data.city', 'Musanze');

        $this->deleteJson("/api/v1/admin/theaters/{$theaterId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_admin_can_manage_cancellation_and_rescheduling_policies(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $firstCancellationPolicyId = $this->postJson('/api/v1/admin/cancellation-policies', [
            'policy_name' => 'Two-hour cancellation',
            'minimum_notice_hours' => 2,
            'fee_type' => 'percentage',
            'fee_value' => 10,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->json('data.policy_id');
        $secondCancellationPolicyId = $this->postJson('/api/v1/admin/cancellation-policies', [
            'policy_name' => 'Six-hour cancellation',
            'minimum_notice_hours' => 6,
            'fee_type' => 'fixed',
            'fee_value' => 500,
        ])->assertCreated()
            ->json('data.policy_id');
        $this->assertDatabaseHas('cancellation_policies', [
            'policy_id' => $firstCancellationPolicyId,
            'status' => 'inactive',
        ]);
        $this->patchJson("/api/v1/admin/cancellation-policies/{$secondCancellationPolicyId}", [
            'fee_type' => 'percentage',
            'fee_value' => 101,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('fee_value');
        $this->deleteJson("/api/v1/admin/cancellation-policies/{$secondCancellationPolicyId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $firstReschedulingPolicyId = $this->postJson('/api/v1/admin/rescheduling-policies', [
            'policy_name' => 'Four-hour rescheduling',
            'minimum_notice_hours' => 4,
        ])->assertCreated()
            ->json('data.policy_id');
        $secondReschedulingPolicyId = $this->postJson('/api/v1/admin/rescheduling-policies', [
            'policy_name' => 'Eight-hour rescheduling',
            'minimum_notice_hours' => 8,
        ])->assertCreated()
            ->json('data.policy_id');
        $this->assertDatabaseHas('rescheduling_policies', [
            'policy_id' => $firstReschedulingPolicyId,
            'status' => 'inactive',
        ]);
        $this->patchJson("/api/v1/admin/rescheduling-policies/{$secondReschedulingPolicyId}", [
            'minimum_notice_hours' => 12,
        ])->assertOk()
            ->assertJsonPath('data.minimum_notice_hours', 12);
    }

    public function test_admin_can_manage_customer_and_staff_accounts_without_role_escalation(): void
    {
        Mail::fake();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $customerId = $this->postJson('/api/v1/admin/users', [
            'name' => 'Example Customer',
            'email' => 'example-customer@example.test',
            'password' => 'Customer-secret-123!',
            'password_confirmation' => 'Customer-secret-123!',
            'role' => 'admin',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'customer')
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonMissingPath('data.verification_link')
            ->assertJsonMissingPath('data.password')
            ->json('data.user_id');

        $this->patchJson("/api/v1/admin/users/{$customerId}", [
            'name' => 'Updated Customer',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Customer');

        $this->deleteJson("/api/v1/admin/users/{$customerId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $staffId = $this->postJson('/api/v1/admin/staff', [
            'name' => 'Example Staff',
            'email' => 'example-staff@example.test',
            'password' => 'Staff-secret-1234!',
            'password_confirmation' => 'Staff-secret-1234!',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonPath('data.status', 'inactive')
            ->json('data.user_id');

        $this->getJson('/api/v1/admin/staff')
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $staffId);

        $this->deleteJson("/api/v1/admin/staff/{$staffId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $managerId = $this->postJson('/api/v1/admin/staff', [
            'name' => 'Example Cinema Manager',
            'email' => 'example-manager@example.test',
            'password' => 'Manager-secret-1234!',
            'password_confirmation' => 'Manager-secret-1234!',
            'role' => 'cinema_manager',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'cinema_manager')
            ->json('data.user_id');

        Sanctum::actingAs(User::findOrFail($managerId));

        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_show_overlap_and_invalid_ticket_inventory_are_rejected(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $show = Show::query()->firstOrFail();

        $this->postJson('/api/v1/admin/shows', [
            'movie_id' => $show->movie_id,
            'aud_id' => $show->aud_id,
            'show_type' => '2D',
            'show_date' => $show->show_date->toDateString(),
            'start_time' => '18:00:00',
            'language' => 'English',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('start_time');

        $this->postJson('/api/v1/admin/ticket-types', [
            'show_id' => $show->getKey(),
            'name' => 'Limited',
            'price' => 5000,
            'quantity_total' => 2,
            'quantity_remaining' => 3,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('quantity_remaining');
    }

    public function test_login_issues_a_token_and_logout_revokes_it(): void
    {
        User::factory()->create([
            'email' => 'api-admin@example.test',
            'password' => 'test-password',
            'role' => 'admin',
        ]);

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'api-admin@example.test',
            'password' => 'test-password',
        ])->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonMissingPath('data.user.password')
            ->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/user')->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/user')->assertUnauthorized();
    }
}

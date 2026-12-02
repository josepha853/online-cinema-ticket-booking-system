<?php

namespace Tests\Feature;

use App\Models\Feedback;
use App\Models\Promotion;
use App\Models\Show;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminConsoleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_returns_summary_and_chart_data_and_is_admin_only(): void
    {
        $this->seed();
        $admin = User::factory()->create(['role' => 'admin']);
        $adminToken = $admin->createToken('admin-dashboard')->plainTextToken;

        $this->withToken($adminToken)->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'summary' => [
                        'total_bookings',
                        'tickets_sold',
                        'revenue',
                        'active_users',
                        'upcoming_shows',
                        'cancellations',
                        'refunds',
                        'occupancy_rate',
                        'pending_payments',
                        'open_fraud_signals',
                    ],
                    'charts' => [
                        'daily_ticket_sales',
                        'revenue_by_theater',
                        'occupancy_by_show',
                        'top_movies',
                    ],
                ],
            ]);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
    }

    public function test_admin_can_run_every_report_and_export_csv_and_pdf(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $reports = [
            'daily-ticket-sales',
            'revenue-analysis',
            'theater-performance',
            'show-occupancy',
            'movie-ranking',
            'ticket-category-analysis',
            'cancellation-analysis',
            'refund-summary',
            'loyalty-program',
            'feedback-ratings',
            'staff-check-in-activity',
            'fraud-monitoring',
            'audit-trail',
        ];

        foreach ($reports as $report) {
            $this->getJson("/api/v1/admin/reports/{$report}")
                ->assertOk()
                ->assertJsonStructure(['data', 'meta']);
        }

        $this->getJson('/api/v1/admin/reports/daily-ticket-sales?to='.now()->toDateString())
            ->assertOk();
        $this->getJson('/api/v1/admin/reports/daily-ticket-sales?from=2026-11-13&to=2026-11-12')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $csv = $this->get('/api/v1/admin/reports/show-occupancy/export?format=csv');
        $csv->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=show-occupancy.csv');
        $this->assertStringContainsString('sellable_seats', $csv->streamedContent());

        $this->get('/api/v1/admin/reports/show-occupancy/export?format=pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'report.exported',
            'target_table' => 'reports',
            'target_id' => 'show-occupancy',
        ]);
    }

    public function test_report_and_fraud_access_is_limited_by_role(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'customer']));

        $this->getJson('/api/v1/admin/reports/show-occupancy')->assertForbidden();
        $this->getJson('/api/v1/admin/fraud-flags')->assertForbidden();
        $this->postJson('/api/v1/admin/theaters', [
            'name' => 'Restricted Cinema',
            'address' => '1 Restricted Road',
            'city' => 'Kigali',
        ])->assertForbidden();
    }

    public function test_admin_can_create_promotions_and_audit_feedback_moderation(): void
    {
        $this->seed();
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $promotionId = $this->postJson('/api/v1/admin/promotions', [
            'code' => 'summer-2026',
            'discount_type' => 'percentage',
            'discount_value' => 15,
            'start_date' => now()->toDateString(),
            'expiry_date' => now()->addMonth()->toDateString(),
            'usage_limit' => 100,
        ])->assertCreated()
            ->assertJsonPath('data.code', 'SUMMER-2026')
            ->assertJsonPath('data.status', 'active')
            ->json('data.promotion_id');

        $this->postJson('/api/v1/admin/promotions', [
            'code' => 'TOO-MUCH',
            'discount_type' => 'percentage',
            'discount_value' => 101,
            'start_date' => now()->toDateString(),
            'expiry_date' => now()->addMonth()->toDateString(),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('discount_value');

        $this->deleteJson("/api/v1/admin/promotions/{$promotionId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $user = User::factory()->create();
        $show = Show::query()->firstOrFail();
        $feedback = Feedback::query()->create([
            'user_id' => $user->getKey(),
            'show_id' => $show->getKey(),
            'rating' => 4,
            'comment' => 'A good show.',
            'status' => 'pending',
            'created_at' => now(),
        ]);

        $this->getJson('/api/v1/admin/feedback?status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.feedback_id', $feedback->getKey());

        $this->patchJson("/api/v1/admin/feedback/{$feedback->getKey()}", [
            'status' => 'approved',
        ])->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->getKey(),
            'action' => 'feedback.moderated',
            'target_table' => 'feedback',
            'target_id' => (string) $feedback->getKey(),
        ]);
        $this->assertSame(1, Promotion::query()->count());
    }

    public function test_admin_movie_poster_upload_is_validated_and_stored(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        Storage::fake('public');

        $image = new UploadedFile(
            base_path('resources/js/src/assets/logo.png'),
            'poster.png',
            'image/png',
            null,
            true,
        );
        $response = $this->postJson('/api/v1/admin/movies', [
            'title' => 'Poster Upload Test',
            'language' => 'English',
            'duration' => 100,
            'poster' => $image,
        ])->assertCreated();

        Storage::disk('public')->assertExists($response->json('data.poster_path'));

        $webpPoster = new UploadedFile(
            base_path('resources/js/src/assets/Night Pulse.png'),
            'night-pulse.png',
            'image/png',
            null,
            true,
        );
        $webpResponse = $this->postJson('/api/v1/admin/movies', [
            'title' => 'WebP Poster Upload Test',
            'language' => 'English',
            'duration' => 100,
            'poster' => $webpPoster,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('poster');

        $this->postJson('/api/v1/admin/movies', [
            'title' => 'Invalid Poster Test',
            'language' => 'English',
            'duration' => 100,
            'poster' => UploadedFile::fake()->create('not-an-image.txt', 10, 'text/plain'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('poster');
    }
}

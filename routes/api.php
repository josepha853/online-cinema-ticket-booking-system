<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AuditoriumController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CancellationPolicyController;
use App\Http\Controllers\Api\CustomerFeedbackController;
use App\Http\Controllers\Api\CustomerLoyaltyController;
use App\Http\Controllers\Api\CustomerNotificationController;
use App\Http\Controllers\Api\FavoriteMovieController;
use App\Http\Controllers\Api\FraudFlagController;
use App\Http\Controllers\Api\FeedbackModerationController;
use App\Http\Controllers\Api\ManagerOperationsController;
use App\Http\Controllers\Api\MovieController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\PublicCatalogController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReschedulingPolicyController;
use App\Http\Controllers\Api\SeatController;
use App\Http\Controllers\Api\SeatingLayoutController;
use App\Http\Controllers\Api\ShowController;
use App\Http\Controllers\Api\ShowSeatController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StaffOperationsController;
use App\Http\Controllers\Api\TheaterController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\TicketTypeController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/catalog/filters', [PublicCatalogController::class, 'filters']);
    Route::get('/catalog/movies', [PublicCatalogController::class, 'movies']);
    Route::get('/catalog/shows/{show}', [PublicCatalogController::class, 'show']);

    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/auth/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1');
    Route::post('/auth/resend-otp', [AuthController::class, 'resendOtp'])->middleware('throttle:3,1');
    Route::post('/email/resend-verification', [AuthController::class, 'resendOtp'])
        ->middleware('throttle:3,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::middleware('account.active')->group(function () {
            Route::get('/auth/user', [AuthController::class, 'user']);
            Route::match(['put', 'patch'], '/auth/password', [AuthController::class, 'updatePassword']);
            Route::get('/shows/{show}/seats', [ShowSeatController::class, 'index']);

            Route::middleware('role:customer')->group(function () {
                Route::patch('/auth/profile', [AuthController::class, 'updateProfile']);
                Route::get('/payment-options', [PaymentController::class, 'options']);
                Route::post('/shows/{show}/seat-holds', [ShowSeatController::class, 'hold'])->middleware('throttle:30,1');
                Route::delete('/shows/{show}/seat-holds', [ShowSeatController::class, 'release']);
                Route::post('/shows/{show}/booking-quotes', [BookingController::class, 'quote'])->middleware('throttle:30,1');
                Route::post('/shows/{show}/bookings', [BookingController::class, 'store'])->middleware('throttle:30,1');
                Route::get('/wallet', [WalletController::class, 'show']);
                Route::post('/wallet/top-ups', [WalletController::class, 'topUp'])->middleware('throttle:10,1');
                Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
                Route::get('/loyalty', [CustomerLoyaltyController::class, 'show']);
                Route::get('/loyalty/transactions', [CustomerLoyaltyController::class, 'transactions']);
                Route::get('/notifications', [CustomerNotificationController::class, 'index']);
                Route::patch('/notifications/read-all', [CustomerNotificationController::class, 'markAllRead']);
                Route::patch('/notifications/{notification}/read', [CustomerNotificationController::class, 'markRead']);
                Route::get('/favorites', [FavoriteMovieController::class, 'index']);
                Route::post('/favorites', [FavoriteMovieController::class, 'store']);
                Route::delete('/favorites/{movie}', [FavoriteMovieController::class, 'destroy']);
                Route::get('/feedback/mine', [CustomerFeedbackController::class, 'index']);
                Route::post('/feedback', [CustomerFeedbackController::class, 'store']);
            });

            Route::middleware('role:customer,admin')->group(function () {
                Route::get('/bookings', [BookingController::class, 'index']);
                Route::get('/bookings/{booking}', [BookingController::class, 'show']);
                Route::delete('/bookings/{booking}', [BookingController::class, 'destroy']);
                Route::post('/bookings/{booking}/reschedule', [BookingController::class, 'reschedule']);
                Route::post('/bookings/{booking}/payments', [PaymentController::class, 'store'])->middleware('role:customer')->middleware('throttle:10,1');
                Route::get('/payments/{payment}', [PaymentController::class, 'show'])->middleware('role:customer')->middleware('throttle:20,1');
                Route::get('/tickets/{ticket}/qr', [TicketController::class, 'qr'])->middleware('throttle:30,1');
            });

            Route::middleware('role:staff,cinema_manager')->prefix('staff')->group(function () {
                Route::get('/dashboard', [StaffOperationsController::class, 'dashboard']);
                Route::get('/check-ins', [StaffOperationsController::class, 'checkIns']);
                Route::get('/shows', [StaffOperationsController::class, 'shows']);
                Route::post('/group-bookings', [StaffOperationsController::class, 'createGroupBooking']);
                Route::get('/cash-collections', [StaffOperationsController::class, 'cashCollections']);
                Route::post('/cash-collections/{payment}/collect', [StaffOperationsController::class, 'collectCash']);
                Route::get('/cancellations', [StaffOperationsController::class, 'cancellations']);
                Route::post('/cancellations/{cancellation}/review', [StaffOperationsController::class, 'reviewCancellation']);
            });

            Route::middleware('role:cinema_manager,admin')->prefix('manager')->group(function () {
                Route::get('/dashboard', [ManagerOperationsController::class, 'dashboard']);
                Route::get('/ticket-sales', [ManagerOperationsController::class, 'ticketSales']);
                Route::get('/revenue', [ManagerOperationsController::class, 'revenue']);
                Route::get('/occupancy', [ManagerOperationsController::class, 'occupancy']);
                Route::get('/staff-activity', [ManagerOperationsController::class, 'staffActivity']);
            });

            Route::post('/ticket-checkins', [TicketController::class, 'checkIn'])
                ->middleware('role:staff,cinema_manager,admin')
                ->middleware('throttle:60,1');

            Route::prefix('admin')->middleware('role:admin')->group(function () {
                Route::get('/dashboard', [AdminDashboardController::class, 'show']);
                Route::apiResource('users', UserController::class);
                Route::apiResource('staff', StaffController::class);
                Route::apiResource('theaters', TheaterController::class);
                Route::apiResource('auditoriums', AuditoriumController::class);
                Route::apiResource('seating-layouts', SeatingLayoutController::class);
                Route::apiResource('seats', SeatController::class);
                Route::apiResource('movies', MovieController::class);
                Route::apiResource('shows', ShowController::class);
                Route::apiResource('ticket-types', TicketTypeController::class);
                Route::apiResource('cancellation-policies', CancellationPolicyController::class);
                Route::apiResource('rescheduling-policies', ReschedulingPolicyController::class);
                Route::apiResource('promotions', PromotionController::class);
                Route::get('/feedback', [FeedbackModerationController::class, 'index']);
                Route::patch('/feedback/{feedback}', [FeedbackModerationController::class, 'update']);
            });

            Route::prefix('admin')->middleware('role:admin,cinema_manager')->group(function () {
                Route::get('/reports/{report}', [ReportController::class, 'show']);
                Route::get('/reports/{report}/export', [ReportController::class, 'export']);
                Route::middleware('role:admin')->group(function () {
                    Route::get('/fraud-flags', [FraudFlagController::class, 'index']);
                    Route::patch('/fraud-flags/{fraudFlag}', [FraudFlagController::class, 'update']);
                });
            });
        });
    });
});

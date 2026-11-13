<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\Feedback;
use App\Models\Ticket;
use App\Models\WalletTransaction;
use App\Policies\BookingPolicy;
use App\Policies\FeedbackPolicy;
use App\Policies\TicketPolicy;
use App\Policies\WalletTransactionPolicy;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Booking::class, BookingPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::policy(WalletTransaction::class, WalletTransactionPolicy::class);
        Gate::policy(Feedback::class, FeedbackPolicy::class);

        ResetPassword::createUrlUsing(static function (User $user, string $token): string {
            $url = rtrim((string) config('app.frontend_url'), '/').'/reset-password';

            return $url.'?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
        });

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}

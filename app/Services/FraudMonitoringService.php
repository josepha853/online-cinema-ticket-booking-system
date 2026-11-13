<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FraudFlag;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FraudMonitoringService
{
    /**
     * @return array<string, int>
     */
    public function scan(): array
    {
        if (! config('cinema.fraud.enabled', true)) {
            return ['disabled' => 1];
        }

        return DB::transaction(fn (): array => [
            'duplicate_accounts' => $this->flagDuplicateAccounts(),
            'failed_payments' => $this->flagFailedPayments(),
            'cancellations' => $this->flagFrequentCancellations(),
            'booking_conflicts' => $this->flagBookingConflicts(),
        ], 3);
    }

    private function flagDuplicateAccounts(): int
    {
        $created = 0;
        $duplicatePhones = DB::table('users')
            ->select('phone')
            ->whereNotNull('phone')
            ->whereRaw("TRIM(phone) <> ''")
            ->groupBy('phone')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('phone');

        foreach ($duplicatePhones as $phone) {
            $userIds = DB::table('users')->where('phone', $phone)->pluck('user_id');
            foreach ($userIds as $userId) {
                $created += (int) $this->createFlag(
                    (int) $userId,
                    null,
                    'duplicate_account',
                    'Multiple accounts share a phone number; verify whether the accounts belong to the same person.',
                    hash('sha256', 'duplicate-phone:'.$phone.':'.$userId),
                );
            }
        }

        $duplicateEmails = DB::table('users')
            ->selectRaw('LOWER(TRIM(email)) AS normalized_email')
            ->groupByRaw('LOWER(TRIM(email))')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('normalized_email');

        foreach ($duplicateEmails as $email) {
            $userIds = DB::table('users')
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->pluck('user_id');
            foreach ($userIds as $userId) {
                $created += (int) $this->createFlag(
                    (int) $userId,
                    null,
                    'duplicate_account',
                    'Multiple accounts use the same normalized email address; verify account ownership.',
                    hash('sha256', 'duplicate-email:'.$email.':'.$userId),
                );
            }
        }

        return $created;
    }

    private function flagFailedPayments(): int
    {
        $threshold = (int) config('cinema.fraud.failed_payment_limit', 3);
        $cutoff = now()->subMinutes((int) config('cinema.fraud.failed_payment_window_minutes', 15));
        $groups = DB::table('payments')
            ->join('bookings', 'bookings.booking_id', '=', 'payments.booking_id')
            ->where('payments.status', 'failed')
            ->where('payments.failed_at', '>=', $cutoff)
            ->select('bookings.user_id')
            ->selectRaw('COUNT(DISTINCT payments.payment_id) AS attempts')
            ->selectRaw('MAX(payments.payment_id) AS latest_payment_id')
            ->selectRaw('MAX(payments.booking_id) AS latest_booking_id')
            ->groupBy('bookings.user_id')
            ->havingRaw('COUNT(DISTINCT payments.payment_id) >= ?', [$threshold])
            ->get();

        return $this->createFlagsForGroups($groups, 'repeated_payment_failures', function ($group): string {
            return "This customer had {$group->attempts} failed payment attempts in the configured time window.";
        });
    }

    private function flagFrequentCancellations(): int
    {
        $threshold = (int) config('cinema.fraud.cancellation_limit', 3);
        $cutoff = now()->subHours((int) config('cinema.fraud.cancellation_window_hours', 24));
        $groups = DB::table('cancellations')
            ->join('bookings', 'bookings.booking_id', '=', 'cancellations.booking_id')
            ->where('cancellations.status', 'processed')
            ->where('cancellations.created_at', '>=', $cutoff)
            ->select('bookings.user_id')
            ->selectRaw('COUNT(DISTINCT cancellations.cancellation_id) AS attempts')
            ->selectRaw('MAX(cancellations.cancellation_id) AS latest_event_id')
            ->selectRaw('MAX(cancellations.booking_id) AS latest_booking_id')
            ->groupBy('bookings.user_id')
            ->havingRaw('COUNT(DISTINCT cancellations.cancellation_id) >= ?', [$threshold])
            ->get();

        return $this->createFlagsForGroups($groups, 'frequent_cancellations', function ($group): string {
            return "This customer had {$group->attempts} cancellations in the configured time window.";
        });
    }

    private function flagBookingConflicts(): int
    {
        $threshold = (int) config('cinema.fraud.booking_conflict_limit', 3);
        $cutoff = now()->subMinutes((int) config('cinema.fraud.booking_conflict_window_minutes', 10));
        $groups = DB::table('audit_logs')
            ->where('action', 'booking.create_rejected')
            ->whereNotNull('user_id')
            ->where('created_at', '>=', $cutoff)
            ->select('user_id')
            ->selectRaw('COUNT(*) AS attempts')
            ->selectRaw('MAX(log_id) AS latest_event_id')
            ->selectRaw('MAX(target_id) AS latest_booking_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) >= ?', [$threshold])
            ->get();

        return $this->createFlagsForGroups($groups, 'repeated_booking_conflicts', function ($group): string {
            return "This customer had {$group->attempts} rejected booking attempts in the configured time window.";
        }, false);
    }

    private function createFlagsForGroups(
        Collection $groups,
        string $type,
        callable $description,
        bool $latestIdIsBooking = true,
    ): int {
        $created = 0;
        foreach ($groups as $group) {
            $eventId = $group->latest_payment_id ?? $group->latest_event_id;
            $bookingId = $latestIdIsBooking ? ($group->latest_booking_id ?? null) : null;
            $created += (int) $this->createFlag(
                (int) $group->user_id,
                $bookingId,
                $type,
                $description($group),
                hash('sha256', $type.':'.$group->user_id.':'.$eventId),
            );
        }

        return $created;
    }

    private function createFlag(
        int $userId,
        int|string|null $bookingId,
        string $type,
        string $description,
        string $fingerprint,
    ): bool {
        $flag = FraudFlag::query()->firstOrCreate(
            ['fingerprint' => $fingerprint],
            [
                'user_id' => $userId,
                'booking_id' => $bookingId,
                'flag_type' => $type,
                'description' => $description,
                'status' => 'open',
                'created_at' => now(),
            ],
        );

        if (! $flag->wasRecentlyCreated) {
            return false;
        }

        AuditLog::query()->create([
            'user_id' => null,
            'action' => 'fraud.flag_created',
            'target_table' => 'fraud_flags',
            'target_id' => (string) $flag->getKey(),
            'details' => [
                'flag_type' => $type,
                'booking_id' => $bookingId,
                'classification' => 'investigation_signal',
            ],
            'created_at' => now(),
        ]);

        return true;
    }
}

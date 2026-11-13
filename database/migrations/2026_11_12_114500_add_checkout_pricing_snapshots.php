<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('subtotal', 10, 2)->default(0)->after('show_id');
            $table->foreignId('promotion_id')->nullable()->after('subtotal')
                ->constrained('promotions', 'promotion_id')->nullOnDelete();
            $table->string('promotion_code')->nullable()->after('promotion_id');
            $table->decimal('promotion_discount', 10, 2)->default(0)->after('promotion_code');
            $table->unsignedInteger('loyalty_points_redeemed')->default(0)->after('promotion_discount');
            $table->decimal('loyalty_discount', 10, 2)->default(0)->after('loyalty_points_redeemed');
            $table->decimal('booking_fee', 10, 2)->default(0)->after('loyalty_discount');
            $table->char('currency', 3)->default('RWF')->after('booking_fee');
            $table->foreignId('cancellation_policy_id')->nullable()->after('currency')
                ->constrained('cancellation_policies', 'policy_id')->nullOnDelete();
            $table->string('cancellation_policy_name')->nullable()->after('cancellation_policy_id');
            $table->unsignedInteger('cancellation_minimum_notice_hours')->nullable()->after('cancellation_policy_name');
            $table->string('cancellation_fee_type')->nullable()->after('cancellation_minimum_notice_hours');
            $table->decimal('cancellation_fee_value', 10, 2)->nullable()->after('cancellation_fee_type');
        });

        Schema::table('promotion_usage', function (Blueprint $table) {
            $table->string('status')->default('used')->after('discount_amount');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('idempotency_key', 128)->nullable()->after('payment_reference');
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');
            $table->char('currency', 3)->nullable()->after('amount');
            $table->unique(['booking_id', 'idempotency_key'], 'payments_booking_idempotency_unique');
        });

        DB::table('bookings')
            ->select('booking_id')
            ->orderBy('booking_id')
            ->chunkById(100, function ($bookings): void {
                foreach ($bookings as $booking) {
                    $subtotal = DB::table('booking_items')
                        ->where('booking_id', $booking->booking_id)
                        ->sum('price');
                    DB::table('bookings')
                        ->where('booking_id', $booking->booking_id)
                        ->update(['subtotal' => number_format((float) $subtotal, 2, '.', '')]);
                }
            }, 'booking_id');
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_booking_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'request_hash', 'currency']);
        });

        Schema::table('promotion_usage', function (Blueprint $table) {
            $table->dropColumn('status');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropConstrainedForeignId('cancellation_policy_id');
            $table->dropColumn([
                'subtotal',
                'promotion_code',
                'promotion_discount',
                'loyalty_points_redeemed',
                'loyalty_discount',
                'booking_fee',
                'currency',
                'cancellation_policy_name',
                'cancellation_minimum_notice_hours',
                'cancellation_fee_type',
                'cancellation_fee_value',
            ]);
        });
    }
};

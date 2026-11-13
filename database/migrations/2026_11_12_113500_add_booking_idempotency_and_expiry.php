<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('idempotency_key', 128)->nullable()->after('booking_reference');
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');
            $table->timestamp('expires_at')->nullable()->after('status');
            $table->unique(['user_id', 'idempotency_key'], 'bookings_user_idempotency_unique');
            $table->index(['status', 'expires_at'], 'bookings_status_expiry_index');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->unique('booking_item_id', 'tickets_booking_item_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropUnique('tickets_booking_item_unique');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_status_expiry_index');
            $table->dropUnique('bookings_user_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'request_hash', 'expires_at']);
        });
    }
};

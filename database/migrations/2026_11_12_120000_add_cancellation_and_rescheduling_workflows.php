<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cancellations', function (Blueprint $table) {
            $table->unique('booking_id');
            $table->timestamp('processed_at')->nullable()->after('created_at');
        });

        Schema::create('rescheduling_policies', function (Blueprint $table) {
            $table->id('policy_id');
            $table->string('policy_name');
            $table->unsignedInteger('minimum_notice_hours');
            $table->string('status')->default('active');
        });

        Schema::create('rescheduling_requests', function (Blueprint $table) {
            $table->id('rescheduling_request_id');
            $table->foreignId('booking_id')->constrained('bookings', 'booking_id');
            $table->foreignId('requested_by')->constrained('users', 'user_id');
            $table->foreignId('old_show_id')->constrained('shows', 'show_id');
            $table->foreignId('new_show_id')->constrained('shows', 'show_id');
            $table->foreignId('policy_id')->nullable()->constrained('rescheduling_policies', 'policy_id')->nullOnDelete();
            $table->string('policy_name')->nullable();
            $table->unsignedInteger('minimum_notice_hours');
            $table->string('idempotency_key', 128);
            $table->string('request_hash', 64);
            $table->json('old_items');
            $table->json('new_items');
            $table->decimal('price_difference', 10, 2)->default(0);
            $table->text('reason')->nullable();
            $table->string('status')->default('processed');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();

            $table->unique(['booking_id', 'idempotency_key']);
            $table->index(['booking_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rescheduling_requests');
        Schema::dropIfExists('rescheduling_policies');

        Schema::table('cancellations', function (Blueprint $table) {
            $table->dropUnique('cancellations_booking_id_unique');
            $table->dropColumn('processed_at');
        });
    }
};

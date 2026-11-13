<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('id', 'user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable();
            $table->string('role')->default('customer');
            $table->string('status')->default('active');
        });

        Schema::create('theaters', function (Blueprint $table) {
            $table->id('theater_id');
            $table->string('name');
            $table->string('address');
            $table->string('contact')->nullable();
            $table->string('city');
            $table->string('status')->default('active');
        });

        Schema::create('auditoriums', function (Blueprint $table) {
            $table->id('aud_id');
            $table->foreignId('theater_id')->constrained('theaters', 'theater_id');
            $table->string('name');
            $table->unsignedInteger('capacity');
            $table->string('status')->default('active');

            $table->unique(['theater_id', 'name']);
        });

        Schema::create('seating_layouts', function (Blueprint $table) {
            $table->id('layout_id');
            $table->foreignId('aud_id')->constrained('auditoriums', 'aud_id');
            $table->string('layout_name');
            $table->json('layout_data');
            $table->unsignedInteger('version')->default(1);
            $table->string('status')->default('active');

            $table->unique(['aud_id', 'version']);
        });

        Schema::create('seats', function (Blueprint $table) {
            $table->id('seat_id');
            $table->foreignId('aud_id')->constrained('auditoriums', 'aud_id');
            $table->string('row_label', 10);
            $table->unsignedSmallInteger('seat_number');
            $table->string('seat_type')->default('standard');
            $table->string('status')->default('available');

            $table->unique(['aud_id', 'row_label', 'seat_number']);
        });

        Schema::create('movies', function (Blueprint $table) {
            $table->id('movie_id');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('genre')->nullable();
            $table->text('cast')->nullable();
            $table->string('language');
            $table->unsignedSmallInteger('duration');
            $table->string('rating')->nullable();
            $table->string('poster_path')->nullable();
            $table->string('trailer_url')->nullable();
            $table->string('status')->default('active');
        });

        Schema::create('shows', function (Blueprint $table) {
            $table->id('show_id');
            $table->foreignId('movie_id')->constrained('movies', 'movie_id');
            $table->foreignId('aud_id')->constrained('auditoriums', 'aud_id');
            $table->string('show_type');
            $table->date('show_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('language');
            $table->string('status')->default('scheduled');

            $table->index(['aud_id', 'show_date', 'start_time']);
            $table->index(['movie_id', 'show_date']);
        });

        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id('type_id');
            $table->foreignId('show_id')->constrained('shows', 'show_id');
            $table->string('name');
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('quantity_total');
            $table->unsignedInteger('quantity_remaining');

            $table->unique(['show_id', 'name']);
        });

        Schema::create('show_seats', function (Blueprint $table) {
            $table->id('show_seat_id');
            $table->foreignId('show_id')->constrained('shows', 'show_id');
            $table->foreignId('seat_id')->constrained('seats', 'seat_id');
            $table->string('status')->default('available');
            $table->timestamp('hold_expires_at')->nullable();

            $table->unique(['show_id', 'seat_id']);
            $table->index(['show_id', 'status']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id('booking_id');
            $table->foreignId('user_id')->constrained('users', 'user_id');
            $table->string('booking_reference')->unique();
            $table->foreignId('show_id')->constrained('shows', 'show_id');
            $table->decimal('total_amount', 10, 2);
            $table->string('status')->default('pending');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('booking_items', function (Blueprint $table) {
            $table->id('booking_item_id');
            $table->foreignId('booking_id')->constrained('bookings', 'booking_id');
            $table->foreignId('ticket_type_id')->constrained('ticket_types', 'type_id');
            $table->foreignId('show_seat_id')->nullable()->constrained('show_seats', 'show_seat_id');
            $table->decimal('price', 10, 2);
            $table->string('status')->default('pending');
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id('ticket_id');
            $table->foreignId('booking_item_id')->constrained('booking_items', 'booking_item_id');
            $table->string('ticket_code')->unique();
            $table->string('qr_token')->unique();
            $table->boolean('checked_in')->default(false);
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('status')->default('valid');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id('payment_id');
            $table->foreignId('booking_id')->constrained('bookings', 'booking_id');
            $table->string('payment_reference')->nullable()->unique();
            $table->string('method');
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('pending');
            $table->timestamp('paid_at')->nullable();

            $table->index(['booking_id', 'status']);
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id('wallet_id');
            $table->foreignId('user_id')->unique()->constrained('users', 'user_id');
            $table->decimal('balance', 12, 2)->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id('transaction_id');
            $table->foreignId('wallet_id')->constrained('wallets', 'wallet_id');
            $table->foreignId('booking_id')->nullable()->constrained('bookings', 'booking_id');
            $table->string('transaction_type');
            $table->decimal('amount', 12, 2);
            $table->string('reference')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['wallet_id', 'created_at']);
        });

        Schema::create('loyalty_accounts', function (Blueprint $table) {
            $table->id('loyalty_account_id');
            $table->foreignId('user_id')->unique()->constrained('users', 'user_id');
            $table->unsignedInteger('points_balance')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id('loyalty_transaction_id');
            $table->foreignId('user_id')->constrained('users', 'user_id');
            $table->foreignId('booking_id')->nullable()->constrained('bookings', 'booking_id');
            $table->integer('points');
            $table->string('transaction_type');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id('promotion_id');
            $table->string('code')->unique();
            $table->string('discount_type');
            $table->decimal('discount_value', 10, 2);
            $table->date('start_date');
            $table->date('expiry_date');
            $table->unsignedInteger('usage_limit')->nullable();
            $table->string('status')->default('active');
        });

        Schema::create('promotion_usage', function (Blueprint $table) {
            $table->id('usage_id');
            $table->foreignId('promotion_id')->constrained('promotions', 'promotion_id');
            $table->foreignId('user_id')->constrained('users', 'user_id');
            $table->foreignId('booking_id')->constrained('bookings', 'booking_id');
            $table->decimal('discount_amount', 10, 2);
            $table->timestamp('used_at')->useCurrent();

            $table->unique(['promotion_id', 'booking_id']);
        });

        Schema::create('cancellation_policies', function (Blueprint $table) {
            $table->id('policy_id');
            $table->string('policy_name');
            $table->unsignedInteger('minimum_notice_hours');
            $table->string('fee_type');
            $table->decimal('fee_value', 10, 2);
            $table->string('status')->default('active');
        });

        Schema::create('cancellations', function (Blueprint $table) {
            $table->id('cancellation_id');
            $table->foreignId('booking_id')->constrained('bookings', 'booking_id');
            $table->foreignId('requested_by')->constrained('users', 'user_id');
            $table->text('reason')->nullable();
            $table->decimal('fee_amount', 10, 2)->default(0);
            $table->decimal('refund_amount', 10, 2)->default(0);
            $table->string('status')->default('pending');

            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id('refund_id');
            $table->foreignId('booking_id')->constrained('bookings', 'booking_id');
            $table->foreignId('payment_id')->nullable()->constrained('payments', 'payment_id');
            $table->decimal('amount', 10, 2);
            $table->text('reason')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('processed_at')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id('notification_id');
            $table->foreignId('user_id')->constrained('users', 'user_id');
            $table->text('message');
            $table->string('type');
            $table->boolean('is_read')->default(false);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->index(['user_id', 'is_read']);
        });

        Schema::create('feedback', function (Blueprint $table) {
            $table->id('feedback_id');
            $table->foreignId('user_id')->constrained('users', 'user_id');
            $table->foreignId('show_id')->constrained('shows', 'show_id');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status')->default('pending');

            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'show_id']);
        });

        Schema::create('fraud_flags', function (Blueprint $table) {
            $table->id('flag_id');
            $table->foreignId('user_id')->constrained('users', 'user_id');
            $table->foreignId('booking_id')->nullable()->constrained('bookings', 'booking_id');
            $table->string('flag_type');
            $table->text('description')->nullable();
            $table->string('status')->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('users', 'user_id')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id('log_id');
            $table->foreignId('user_id')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->string('action');
            $table->string('target_table');
            $table->string('target_id')->nullable();
            $table->json('details')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->index(['target_table', 'target_id']);
        });

        Schema::create('show_status_history', function (Blueprint $table) {
            $table->id('history_id');
            $table->foreignId('show_id')->constrained('shows', 'show_id');
            $table->string('old_status')->nullable();
            $table->string('new_status');
            $table->foreignId('changed_by')->nullable()->constrained('users', 'user_id')->nullOnDelete();

            $table->timestamp('changed_at')->useCurrent();
        });

        Schema::create('booking_status_history', function (Blueprint $table) {
            $table->id('history_id');
            $table->foreignId('booking_id')->constrained('bookings', 'booking_id');
            $table->string('old_status')->nullable();
            $table->string('new_status');
            $table->foreignId('changed_by')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->text('remarks')->nullable();

            $table->timestamp('changed_at')->useCurrent();
        });

        Schema::create('ticket_checkins', function (Blueprint $table) {
            $table->id('checkin_id');
            $table->foreignId('ticket_id')->constrained('tickets', 'ticket_id');
            $table->foreignId('staff_id')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->timestamp('checked_in_at')->useCurrent();
            $table->string('result');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_checkins');
        Schema::dropIfExists('booking_status_history');
        Schema::dropIfExists('show_status_history');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('fraud_flags');
        Schema::dropIfExists('feedback');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('cancellations');
        Schema::dropIfExists('cancellation_policies');
        Schema::dropIfExists('promotion_usage');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('loyalty_transactions');
        Schema::dropIfExists('loyalty_accounts');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('booking_items');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('show_seats');
        Schema::dropIfExists('ticket_types');
        Schema::dropIfExists('shows');
        Schema::dropIfExists('movies');
        Schema::dropIfExists('seats');
        Schema::dropIfExists('seating_layouts');
        Schema::dropIfExists('auditoriums');
        Schema::dropIfExists('theaters');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'role', 'status']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('user_id', 'id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fraud_flags', function (Blueprint $table) {
            $table->char('fingerprint', 64)->nullable()->unique();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['status', 'created_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('failed_at')->nullable();
            $table->index(['status', 'failed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['status', 'failed_at']);
            $table->dropColumn('failed_at');
        });

        Schema::table('fraud_flags', function (Blueprint $table) {
            $table->dropUnique(['fingerprint']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn(['fingerprint', 'review_notes', 'reviewed_at']);
        });
    }
};

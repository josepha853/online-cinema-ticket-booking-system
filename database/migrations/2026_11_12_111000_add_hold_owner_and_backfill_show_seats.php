<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('show_seats', function (Blueprint $table) {
            $table->foreignId('held_by')
                ->nullable()
                ->after('hold_expires_at')
                ->constrained('users', 'user_id')
                ->nullOnDelete();
            $table->index(['status', 'hold_expires_at'], 'show_seats_status_expiry_index');
            $table->index(['show_id', 'held_by', 'status'], 'show_seats_holder_index');
        });

        DB::table('shows')
            ->select(['show_id', 'aud_id'])
            ->orderBy('show_id')
            ->chunkById(100, function ($shows): void {
                foreach ($shows as $show) {
                    $seats = DB::table('seats')
                        ->where('aud_id', $show->aud_id)
                        ->get(['seat_id', 'status']);

                    foreach ($seats->chunk(500) as $seatChunk) {
                        DB::table('show_seats')->insertOrIgnore(
                            $seatChunk->map(fn ($seat): array => [
                                'show_id' => $show->show_id,
                                'seat_id' => $seat->seat_id,
                                'status' => $seat->status === 'available' ? 'available' : 'blocked',
                                'hold_expires_at' => null,
                                'held_by' => null,
                            ])->all()
                        );
                    }
                }
            }, 'show_id');
    }

    public function down(): void
    {
        Schema::table('show_seats', function (Blueprint $table) {
            $table->dropIndex('show_seats_holder_index');
            $table->dropIndex('show_seats_status_expiry_index');
            $table->dropConstrainedForeignId('held_by');
        });
    }
};

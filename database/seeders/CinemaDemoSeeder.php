<?php

namespace Database\Seeders;

use App\Models\Auditorium;
use App\Models\Movie;
use App\Models\SeatingLayout;
use App\Models\Show;
use App\Models\Theater;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CinemaDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Cinema demo data was skipped in production.');

            return;
        }

        DB::transaction(function () {
            $this->seedDemoUsers();

            $theater = Theater::firstOrCreate(
                ['name' => 'Kigali Cinema Demo'],
                [
                    'address' => '1 Demo Avenue',
                    'contact' => '000-000-0000',
                    'city' => 'Kigali',
                    'status' => 'active',
                ]
            );

            $movie = Movie::firstOrCreate(
                ['title' => 'Sample Cinema Feature'],
                [
                    'description' => 'A sample movie for demonstrating cinema bookings.',
                    'genre' => 'Adventure',
                    'language' => 'English',
                    'duration' => 120,
                    'rating' => 'PG',
                    'status' => 'active',
                ]
            );

            $showDate = now()->addDay()->toDateString();
            $halls = [
                ['name' => 'Main Hall', 'start' => '17:00:00'],
                ['name' => 'Screening Hall', 'start' => '20:00:00'],
            ];

            foreach ($halls as $hall) {
                $auditorium = $theater->auditoriums()->firstOrCreate(
                    ['name' => $hall['name']],
                    [
                        'capacity' => 40,
                        'status' => 'active',
                    ]
                );

                $this->seedSeating($auditorium);

                $show = $movie->shows()
                    ->where('aud_id', $auditorium->getKey())
                    ->whereDate('show_date', $showDate)
                    ->where('start_time', $hall['start'])
                    ->first();

                if (! $show) {
                    $show = $movie->shows()->create([
                        'aud_id' => $auditorium->getKey(),
                        'show_date' => $showDate,
                        'start_time' => $hall['start'],
                        'end_time' => Carbon::createFromFormat('Y-m-d H:i:s', $showDate.' '.$hall['start'])
                            ->addMinutes($movie->duration + config('cinema.show_buffer_minutes', 15))
                            ->format('H:i:s'),
                        'show_type' => '2D',
                        'language' => 'English',
                        'status' => 'scheduled',
                    ]);
                }

                $this->seedTicketTypes($show);
                $this->seedShowSeats($show, $auditorium);
            }
        });
    }

    private function seedDemoUsers(): void
    {
        foreach ([
            ['name' => 'Demo Customer', 'email' => 'customer@cinema-booking.test', 'role' => 'customer'],
            ['name' => 'Demo Staff', 'email' => 'staff@cinema-booking.test', 'role' => 'staff'],
        ] as $user) {
            User::firstOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'password' => Hash::make(Str::random(40)),
                    'role' => $user['role'],
                    'status' => 'active',
                ]
            );
        }
    }

    private function seedSeating(Auditorium $auditorium): void
    {
        $rows = ['A', 'B', 'C', 'D'];
        $seatsPerRow = range(1, 10);
        $layoutData = [
            'rows' => array_map(
                fn (string $row): array => ['label' => $row, 'seats' => $seatsPerRow],
                $rows
            ),
        ];

        SeatingLayout::firstOrCreate(
            [
                'aud_id' => $auditorium->getKey(),
                'version' => 1,
            ],
            [
                'layout_name' => 'Standard 4 by 10',
                'layout_data' => $layoutData,
                'status' => 'active',
            ]
        );

        foreach ($rows as $row) {
            foreach ($seatsPerRow as $seatNumber) {
                $auditorium->seats()->firstOrCreate(
                    [
                        'row_label' => $row,
                        'seat_number' => $seatNumber,
                    ],
                    [
                        'seat_type' => 'standard',
                        'status' => 'available',
                    ]
                );
            }
        }
    }

    private function seedTicketTypes(Show $show): void
    {
        foreach ([
            ['name' => 'Standard', 'price' => 5000],
            ['name' => 'VIP', 'price' => 10000],
        ] as $ticketType) {
            $show->ticketTypes()->firstOrCreate(
                ['name' => $ticketType['name']],
                [
                    'price' => $ticketType['price'],
                    'quantity_total' => 40,
                    'quantity_remaining' => 40,
                ]
            );
        }
    }

    private function seedShowSeats(Show $show, Auditorium $auditorium): void
    {
        $auditorium->seats()->each(function ($seat) use ($show) {
            $show->showSeats()->firstOrCreate(
                ['seat_id' => $seat->getKey()],
                ['status' => 'available']
            );
        });
    }
}

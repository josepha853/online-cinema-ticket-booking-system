<?php

namespace Database\Seeders;

use App\Models\Auditorium;
use App\Models\CancellationPolicy;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Movie;
use App\Models\Promotion;
use App\Models\SeatingLayout;
use App\Models\Show;
use App\Models\Theater;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CinemaRwandaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Cinema demo data was skipped outside local/testing.');

            return;
        }

        DB::transaction(function () {
            $this->seedDemoUsers();
            $movies = $this->seedMovies();
            $showDate = now()->addDay()->toDateString();
            $halls = [
                ['name' => 'Main Hall', 'start' => '17:00:00', 'movie' => 'Sample Cinema Feature'],
                ['name' => 'Screening Hall', 'start' => '20:00:00', 'movie' => 'Lake Kivu Stories'],
            ];

            foreach ([
                ['name' => 'Kigali Cinema Demo', 'address' => 'KN 5 Road, Kigali', 'city' => 'Kigali'],
                ['name' => 'Rubavu Lakeside Cinema', 'address' => 'Gisenyi, Rubavu', 'city' => 'Rubavu'],
                ['name' => 'Musanze Mountain Cinema', 'address' => 'Musanze Town', 'city' => 'Musanze'],
                ['name' => 'Karongi Hills Cinema', 'address' => 'Bwishyura, Karongi', 'city' => 'Karongi'],
            ] as $location) {
                $theater = Theater::firstOrCreate(
                    ['name' => $location['name']],
                    [
                        'address' => $location['address'],
                        'contact' => '000-000-0000',
                        'city' => $location['city'],
                        'status' => 'active',
                    ]
                );

                foreach ($halls as $hall) {
                    $auditorium = $theater->auditoriums()->firstOrCreate(
                        ['name' => $hall['name']],
                        [
                            'capacity' => 40,
                            'status' => 'active',
                        ]
                    );

                    $this->seedSeating($auditorium);
                    $movie = $movies->get($hall['movie']);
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
                            'language' => $movie->language,
                            'status' => 'scheduled',
                        ]);
                    }

                    $this->seedTicketTypes($show);
                    $this->seedShowSeats($show, $auditorium);
                }
            }

            $this->seedCommercialSettings();
        });
    }

    private function seedMovies(): \Illuminate\Support\Collection
    {
        return collect([
            [
                'title' => 'Sample Cinema Feature',
                'description' => 'A sample adventure film for demonstrating cinema bookings.',
                'genre' => 'Adventure',
                'duration' => 120,
                'rating' => 'PG',
            ],
            [
                'title' => 'Lake Kivu Stories',
                'description' => 'A fictional family drama set beside Lake Kivu.',
                'genre' => 'Drama',
                'duration' => 105,
                'rating' => 'PG',
            ],
        ])->mapWithKeys(function (array $attributes): array {
            $movie = Movie::firstOrCreate(
                ['title' => $attributes['title']],
                [
                    ...$attributes,
                    'language' => 'English',
                    'status' => 'active',
                ]
            );

            return [$movie->title => $movie];
        });
    }

    private function seedCommercialSettings(): void
    {
        $customer = User::query()->where('email', 'customer@cinema-booking.test')->firstOrFail();
        $wallet = Wallet::firstOrCreate(
            ['user_id' => $customer->getKey()],
            ['balance' => '25000.00', 'updated_at' => now()]
        );
        WalletTransaction::firstOrCreate(
            ['wallet_id' => $wallet->getKey(), 'reference' => 'demo-opening-credit'],
            [
                'transaction_type' => 'seed_credit',
                'amount' => '25000.00',
                'status' => 'completed',
                'created_at' => now(),
            ]
        );

        $loyalty = LoyaltyAccount::firstOrCreate(
            ['user_id' => $customer->getKey()],
            ['points_balance' => 500, 'updated_at' => now()]
        );
        LoyaltyTransaction::firstOrCreate(
            [
                'user_id' => $customer->getKey(),
                'points' => $loyalty->points_balance,
                'transaction_type' => 'seed_award',
            ],
            ['created_at' => now()]
        );

        Promotion::updateOrCreate(
            ['code' => 'RWANDACINEMA'],
            [
                'discount_type' => 'percentage',
                'discount_value' => 10,
                'start_date' => now()->toDateString(),
                'expiry_date' => now()->addDays(30)->toDateString(),
                'usage_limit' => 250,
                'status' => 'active',
            ]
        );

        CancellationPolicy::firstOrCreate(
            ['policy_name' => 'Demo two-hour cancellation policy'],
            [
                'minimum_notice_hours' => 2,
                'fee_type' => 'none',
                'fee_value' => 0,
                'status' => 'active',
            ]
        );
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
            ['name' => 'Student', 'price' => 3000],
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

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Frontend (React + Material UI)

The customer-facing frontend is a React and TypeScript single-page application served by Laravel through Vite. It currently includes responsive movie discovery, catalog filters and pagination, customer registration/sign-in, and protected account access. The catalog reads from `GET /api/v1/catalog/movies`; sign-in and registration use the Sanctum bearer-token API.

Install the JavaScript dependencies with `npm install`. For local development, run `php artisan serve` and `npm run dev` in separate terminals, then open the Laravel URL (by default `http://127.0.0.1:8000`). Vite's default URL (`http://127.0.0.1:5173`) only serves frontend assets for Laravel and is not the app page. For production assets, run `npm run build`. Set `VITE_API_BASE_URL` when the API is hosted at a different base path; it defaults to `/api/v1`. Run `php artisan storage:link` once so uploaded movie posters in the public disk are available under `/storage`.

The UI is organized under `resources/js/src` into `assets`, `components`, `hooks`, `layouts`, `pages`, `services`, and `utils`. It includes seat selection, checkout, customer account features, and role-specific management screens.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Cinema Booking API Authentication

The API uses Sanctum bearer tokens. Register with `POST /api/v1/auth/register` or sign in with `POST /api/v1/auth/login`, then send the returned token as `Authorization: Bearer <token>`. Authenticated users can sign out with `POST /api/v1/auth/logout` and update their password with `PUT /api/v1/auth/password`. Forgot/reset password endpoints are `POST /api/v1/auth/forgot-password` and `POST /api/v1/auth/reset-password`.

Passwords must contain at least eight characters, an uppercase letter, a number, and a special character. The `cinema:create-admin` console command creates the first administrator with a verified email so the account can sign in immediately.

Registration creates customer accounts only, and both registration and administrator-created accounts use a six-digit OTP sent to the user's email. Administrators can create customer, staff, and cinema-manager accounts through `POST /api/v1/admin/users` (or staff/manager accounts through `POST /api/v1/admin/staff`). New admin-created accounts remain inactive until the user enters the emailed code at `/verify-email` or in the login verification dialog. Codes expire after one hour; users can request a replacement with `POST /api/v1/auth/resend-otp` (also available at `POST /api/v1/email/resend-verification`). The code is stored hashed and is never returned by the API. Login and protected routes require both a verified email and an active account. Admin-only endpoints are protected by server-side role middleware; disabled accounts cannot use protected routes. Booking, ticket, wallet-transaction, and feedback policies verify record ownership.

Tokens expire after 30 days by default; configure `SANCTUM_EXPIRATION` in minutes to change this. Reset links target `FRONTEND_URL/reset-password`. The API is bearer-token based and does not authenticate by cookies, so CSRF protection is not used for these API requests. Use HTTPS in production. Session cookies are secure by default when `APP_ENV=production`; deployments behind a reverse proxy must also configure trusted proxies correctly.

## Theater Seating and Seat Holds

Administrators manage theaters, auditoriums, seating layouts, and individual seats through the `/api/v1/admin` resources. Layouts must contain exactly the auditorium capacity and, when operational individual seats exist, must match their row and seat numbers. Seat status accepts `active`/`available`, `blocked`, and `inactive`; per-show availability is tracked separately. A show can only be scheduled when its active layout and individual seats match the auditorium capacity. Existing show-seat inventory is retained to preserve historical availability.

Authenticated users can read availability with `GET /api/v1/shows/{show}/seats`. Customers can hold available seats with `POST /api/v1/shows/{show}/seat-holds` and release their holds with `DELETE` on that route. Holds are owned by the customer, serialized in a database transaction, and expire after at most `CINEMA_SEAT_HOLD_MINUTES` (10 minutes by default), or at show start if sooner. Expired holds are cleaned up during availability/hold requests and by the `cinema:release-expired-seat-holds` scheduled command. Run Laravel's scheduler continuously with `php artisan schedule:work` in development or configure the standard `schedule:run` cron entry in production.

## Show Scheduling, Ticket Inventory, and Bookings

Administrators create shows with a movie, auditorium, date, start time, and language. The server calculates the end time from the movie duration plus `CINEMA_SHOW_BUFFER_MINUTES` (15 minutes by default); a supplied `end_time` must match that calculation. Overlap checks include shows crossing midnight. Ticket categories track price, total limit, and remaining inventory. The `TicketInventory` service locks and revalidates the show and ticket category before decrementing inventory, while ticket prices cannot be changed after booking items reference them.

Customers first hold seats with `POST /api/v1/shows/{show}/seat-holds`, then create an all-or-nothing pending booking with `POST /api/v1/shows/{show}/bookings`. Send a unique `Idempotency-Key` header (8–128 characters) and an `items` array containing each `seat_id` and `ticket_type_id`. The server validates ownership and expiry of every seat hold, computes the total from current ticket prices, snapshots those prices into booking items, and reserves ticket inventory in the same transaction. Repeating the same request/key returns the original booking; reusing a key with a different request returns `409`.

Optional `promotion_code` and `loyalty_points` inputs are evaluated on the server. Promotions must be active and within their date range; global usage limits include pending reservations, and one customer can use a promotion once by default. Pending promo use is released if the booking is cancelled or expires. The default checkout policy allows only one discount at a time, values each loyalty point at 1 RWF, and caps loyalty redemption at 20% of the subtotal. These settings, the currency, fee policy, and whether promotions may stack with loyalty can be configured through `CINEMA_*` environment values in `config/cinema.php`. Booking fees default to zero and percentage fees are calculated on the pre-discount subtotal.

The booking stores a subtotal, each discount, redeemed points, fee, currency, final total, and a snapshot of the active cancellation policy. Ticket prices remain in booking items. Customers can list/read only their own bookings at `GET /api/v1/bookings` and `GET /api/v1/bookings/{booking}`.

## Cancellation, Rescheduling, and Refunds

`DELETE /api/v1/bookings/{booking}` cancels a pending or confirmed booking. A JSON `reason` is optional. Pending bookings are cancelled without a refund, release seats and inventory, restore redeemed points and promo reservations, and invalidate pending payment intents. Confirmed bookings can be cancelled only before the minimum notice cutoff; the default is 2 hours, configurable with `CINEMA_CANCELLATION_MINIMUM_NOTICE_HOURS` or overridden by the policy snapshot saved on the booking. Cancellation fees use the saved policy's `fixed`/`amount`, `percentage`/`percent`, or `none` fee type. The refund is the paid amount minus the fee.

Eligible refunds are recorded in `refunds` and, by default, credited to the customer's wallet with a wallet transaction. Set `CINEMA_REFUND_MODE=simulated` to record a processed simulated refund without crediting a wallet. `CINEMA_RESTORE_LOYALTY_ON_CANCELLATION` controls whether points redeemed on confirmed bookings are restored; it defaults to `true`. A booking can only have one cancellation record, so retries cannot issue a second refund.

Customers can reschedule a confirmed booking with `POST /api/v1/bookings/{booking}/reschedule`, an `Idempotency-Key` header, and JSON containing the target `show_id` and one `{seat_id, ticket_type_id}` item for each existing booking item. The target must be an active future show of the same movie, retain the ticket categories and quantities, and have all requested seats and ticket inventory available. The old seats remain booked until target inventory is validated, then all seat, inventory, ticket-item, and booking changes commit together. The minimum notice is 2 hours by default (`CINEMA_RESCHEDULING_MINIMUM_NOTICE_HOURS`) and may be overridden by an active row in `rescheduling_policies`.

The rescheduling price difference is calculated from the old and target ticket-category list prices. A positive difference is debited from the customer's wallet; an insufficient balance rejects the request. A negative difference is recorded as a refund, capped at the net amount already paid for the booking, and follows `CINEMA_REFUND_MODE`. The original booking-item prices and total remain as the historical amount paid; rescheduling snapshots, wallet transactions, refunds, and booking status history record the change. Retries with the same idempotency key return the original rescheduling request.

Admins can manage cancellation policies at `/api/v1/admin/cancellation-policies` and rescheduling policies at `/api/v1/admin/rescheduling-policies`. Creating or activating a policy deactivates the previous active policy, while deleting a policy marks it inactive so saved booking/request snapshots remain intact. Environment values supply the default notice periods when no active policy exists; `CINEMA_REFUND_MODE` selects `wallet` or `simulated`.

Customers can pay with exactly three methods through `POST /api/v1/bookings/{booking}/payments`: `wallet` (CinemaBook wallet), `card` (simulated credit/debit card), or `cash` (pay in person at the counter). Every request requires an `Idempotency-Key`; amount and currency always come from the stored booking, and client-supplied amounts are rejected. Card approval is a clearly labeled simulation available only in local and testing environments. Card details stay in the browser and are never sent to or stored by the server. Pay at the counter is offered only when the show starts at least one hour later; the reservation expires 30 minutes before showtime if it is not collected. The authenticated status endpoint `GET /api/v1/payments/{payment}` returns the status of supported payments. Successful wallet and simulated-card payments confirm the booking and issue one ticket per booking item; counter reservations remain unpaid until collected by staff.

Customers can view their wallet with `GET /api/v1/wallet` and their paginated transaction history with `GET /api/v1/wallet/transactions`. A simulated top-up is available through `POST /api/v1/wallet/top-ups` in local and testing environments only; send a positive amount and an `Idempotency-Key` header. The API rejects retries that change the amount, locks the wallet, records a completed wallet transaction and audit log, and returns the existing result on a matching retry. No real payment is processed. To pay a pending booking from the wallet, send `method: "wallet"` and an `Idempotency-Key` to the same payment endpoint. The server locks the customer and wallet, checks the stored booking total against available funds, and debits the wallet, records a completed wallet transaction, marks payment paid, and confirms the booking in one database transaction. A repeated request returns the existing result without another debit. Wallet balances are denominated in the configured checkout currency; eligible refunds and rescheduling adjustments also credit the wallet.

Expired pending bookings are released by the scheduled `cinema:release-expired-seat-holds` command and while seat availability/holds are accessed. Run Laravel's scheduler continuously in development or configure the standard `schedule:run` cron entry in production.

The booking workflow uses transactions and deterministic row-lock ordering. MySQL should use InnoDB to provide row-level locking and `SELECT ... FOR UPDATE`; the SQLite feature tests verify atomic behavior but do not validate MySQL lock semantics.

In a local environment, `php artisan db:seed` adds Rwandan cinema demo data to the configured database without truncating existing tables. The local seeder includes Kigali, Rubavu, Musanze, and Karongi locations, seating, shows, ticket categories, a promotion, wallet/loyalty balances, and saved demo workflows for wallet and card bookings, cash collection, check-in, cancellation/refund, feedback, and fraud monitoring. It uses synthetic demo accounts with randomly generated passwords; it never uses real account credentials. Re-running the workflow seeder keeps booking/payment records from duplicating while retaining audit entries for repeated scan attempts. Demo seeders are skipped in production.

## Ticket QR Codes and Check-in

The booking owner or an administrator can retrieve a confirmed, paid ticket's SVG QR code with `GET /api/v1/tickets/{ticket}/qr`. The QR payload contains only a versioned random verification reference; the token is not included in ticket JSON. Active staff, cinema managers, and administrators can use `POST /api/v1/ticket-checkins` with either `qr_payload` or the printed `ticket_code`, plus the selected `show_id`. The server validates ticket, show, booking, and payment status in a transaction and records the staff member and check-in time. Each ticket can be checked in only once; invalid, cancelled, expired, unpaid, wrong-show, and previously scanned tickets are rejected. Accepted and rejected scans are recorded in `audit_logs`; the verification token itself is never logged.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="CinemaBookingSystem: discover movies, browse showtimes, and manage your bookings.">
        <link rel="icon" type="image/png" href="{{ Vite::asset('resources/js/src/assets/logo.png') }}">
        <title>CinemaBookingSystem</title>
        @viteReactRefresh
        @vite('resources/js/app.tsx')
    </head>
    <body>
        <div id="app"></div>
    </body>
</html>

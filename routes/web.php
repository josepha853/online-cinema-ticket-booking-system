<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::view('/login', 'welcome');
Route::view('/register', 'welcome');
Route::view('/verify-email', 'welcome');
Route::view('/account', 'welcome');
Route::view('/shows/{showId}/book', 'welcome')->whereNumber('showId');
Route::view('/admin/{path?}', 'welcome')->where('path', '.*');
Route::view('/staff/{path?}', 'welcome')->where('path', '.*');
Route::view('/manager/{path?}', 'welcome')->where('path', '.*');

<?php

use Illuminate\Support\Facades\Route;

// Redirect root URL to the front-end index page
Route::get('/', function () {
    return redirect('/ACTIVITY23_LARAVEL/public/index.html');
});

<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/index.html');
});

Route::get('/login.html', function () {
    return response(file_get_contents(base_path('../web/login.html')), 200, [
        'Content-Type' => 'text/html; charset=UTF-8',
    ]);
});

Route::get('/giris', function () {
    return redirect('/login.html'.(request()->getQueryString() ? '?'.request()->getQueryString() : ''));
});

Route::get('/content/{tenant}/{slug?}', [\App\Http\Controllers\PublicContentController::class, 'show'])->middleware('throttle:60,1');

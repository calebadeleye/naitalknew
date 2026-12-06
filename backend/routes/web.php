<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// NAI TALK sign-in (SSO identity provider). Under /api/v1/sso so it reaches Laravel
// without a web-server change; these pages need the web group (session + CSRF).
Route::prefix('api/v1/sso')->middleware(\App\Http\Middleware\SsoPageHeaders::class)->name('sso.')->group(function (): void {
    $c = \App\Http\Controllers\Sso\SignInController::class;
    Route::get('/authorize', [$c, 'start'])->name('authorize');
    Route::get('/login', [$c, 'showLogin'])->name('login');
    Route::post('/login', [$c, 'login'])->middleware('throttle:sso-login');
    Route::get('/code', [$c, 'showCode'])->name('code');
    Route::post('/code', [$c, 'code'])->middleware('throttle:sso-code');
    Route::get('/setup', [$c, 'showEnrol'])->name('enrol')->middleware('throttle:sso-code');
    Route::post('/setup', [$c, 'enrol'])->middleware('throttle:sso-code');
    Route::get('/continue', [$c, 'continue'])->name('continue');
    Route::post('/logout', [$c, 'logout'])->name('logout');
    Route::post('/logout-everywhere', [$c, 'logoutEverywhere'])->name('logout-everywhere');
});

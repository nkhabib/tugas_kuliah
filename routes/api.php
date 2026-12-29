<?php

use App\Http\Controllers\Member\Api\MemberApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('member')->name('api.member.')->group(function (): void {
    Route::post('/register', [MemberApiController::class, 'register'])
        ->middleware('throttle:member-auth')
        ->name('register');

    Route::middleware('auth:member-api')->group(function (): void {
        Route::get('/me', [MemberApiController::class, 'me'])
            ->middleware('member.verified')
            ->name('me');
        Route::post('/logout', [MemberApiController::class, 'logout'])->name('logout');
    });
});

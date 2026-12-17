<?php

use App\Livewire\Admin\Auth\Login;
use App\Livewire\Admin\Auth\ResetPassword;
use App\Livewire\Admin\Dashboard;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('khabib')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', Login::class)->name('login');
        Route::get('/forgot-password', Login::class)
            ->defaults('initialMode', 'forgot')
            ->name('password.request');
        Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
    });

    Route::middleware(['auth', 'admin.role'])->group(function (): void {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
    });
});

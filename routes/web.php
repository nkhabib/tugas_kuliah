<?php

use App\Http\Controllers\Admin\AuthController;
use App\Livewire\Admin\ActivityLogs;
use App\Livewire\Admin\Auth\Login;
use App\Livewire\Admin\Auth\ResetPassword;
use App\Livewire\Admin\Categories;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Profile;
use App\Livewire\Admin\RolePermissions;
use App\Livewire\Admin\Users;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('khabib')->name('admin.')->middleware('security.headers')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', Login::class)->name('login');
        Route::get('/forgot-password', Login::class)
            ->defaults('initialMode', 'forgot')
            ->name('password.request');
        Route::get('/reset-password/{token}', ResetPassword::class)
            ->middleware('signed')
            ->name('password.reset');
    });

    Route::middleware(['auth', 'auth.session', 'admin.role'])->group(function (): void {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
        Route::get('/profile', Profile::class)->name('profile');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        Route::middleware('permission:categories.view')->group(function (): void {
            Route::get('/categories', Categories::class)->name('categories.index');
        });

        Route::middleware('permission:users.view')->group(function (): void {
            Route::get('/users', Users::class)->name('users.index');
        });

        Route::middleware('permission:roles.manage')->group(function (): void {
            Route::get('/roles-permissions', RolePermissions::class)->name('roles.index');
        });

        Route::middleware('permission:activity_logs.view')->group(function (): void {
            Route::get('/activity-logs', ActivityLogs::class)->name('activity-logs.index');
        });
    });
});

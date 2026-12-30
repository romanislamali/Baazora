<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Livewire\Admin\ManageStaff;
use Illuminate\Support\Facades\Route;

// Storefronts and their admin. The current tenant is always set here.

Route::view('/', 'store.home')->name('store.home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');

    Route::middleware('throttle:sensitive')->group(function () {
        Route::post('/login', [LoginController::class, 'store']);
        Route::post('/register', [RegisterController::class, 'store']);
        Route::post('/forgot-password', [PasswordResetController::class, 'store'])->name('password.email');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
    });
});

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::view('/account', 'store.account')->name('account');

    Route::prefix('admin')->name('admin.')->middleware('can:access-admin')->group(function () {
        Route::view('/', 'admin.dashboard')->name('dashboard');
        Route::livewire('/staff', ManageStaff::class)->middleware('can:manage-staff')->name('staff');
    });
});

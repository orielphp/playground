<?php

use App\Http\Controllers\OrielCheckController;
use App\Http\Controllers\OrielFormController;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'Welcome')->name('home');

Route::get('oriel-check', OrielCheckController::class)->name('oriel-check');

Route::get('oriel-form', [OrielFormController::class, 'show'])->name('oriel-form');
Route::post('oriel-form', [OrielFormController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-form.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

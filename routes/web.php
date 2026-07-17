<?php

use App\Http\Controllers\OrielActionsController;
use App\Http\Controllers\OrielCheckController;
use App\Http\Controllers\OrielFormController;
use App\Http\Controllers\OrielUserController;
use App\Http\Controllers\OrielUsersController;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::get('oriel-check', OrielCheckController::class)->name('oriel-check');

Route::get('oriel-users', OrielUsersController::class)->name('oriel-users');
Route::get('oriel-users/{user}', [OrielUserController::class, 'show'])->name('oriel-users.show');
Route::put('oriel-users/{user}', [OrielUserController::class, 'update'])->name('oriel-users.update');
Route::post('oriel-users/{user}/remind', [OrielUserController::class, 'remind'])->name('oriel-users.remind');
Route::post('oriel-users/{user}/deactivate', [OrielUserController::class, 'deactivate'])->name('oriel-users.deactivate');

Route::get('oriel-form', [OrielFormController::class, 'show'])->name('oriel-form');
Route::post('oriel-form', [OrielFormController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-form.store');

Route::get('oriel-actions', [OrielActionsController::class, 'show'])->name('oriel-actions');
Route::post('oriel-actions/notify', [OrielActionsController::class, 'notify'])->name('oriel-actions.notify');
Route::post('oriel-actions/info', [OrielActionsController::class, 'info'])->name('oriel-actions.info');
Route::post('oriel-actions/reset', [OrielActionsController::class, 'reset'])->name('oriel-actions.reset');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

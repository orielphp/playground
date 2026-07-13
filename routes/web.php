<?php

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'Welcome')->name('home');

Route::get('oriel-check', fn () => Inertia::render('OrielCheck', [
    'coreVersion' => InstalledVersions::getPrettyVersion('oriel/oriel'),
]))->name('oriel-check');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

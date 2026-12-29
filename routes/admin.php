<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:access-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');

        Route::livewire('/movies', 'pages::admin.movies.index')->name('movies.index');
        Route::livewire('/movies/create', 'pages::admin.movies.form')->name('movies.create');
        Route::livewire('/movies/{movie}/edit', 'pages::admin.movies.form')->name('movies.edit');
    });

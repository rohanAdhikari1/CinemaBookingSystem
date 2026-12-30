<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:access-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');

        Route::livewire('/shows/create', 'pages::admin.shows.form')->name('shows.create');
        Route::livewire('/shows/{showtime}/edit', 'pages::admin.shows.form')->name('shows.edit');

        Route::livewire('/movies', 'pages::admin.movies.index')->name('movies.index');
        Route::livewire('/movies/create', 'pages::admin.movies.form')->name('movies.create');
        Route::livewire('/movies/{movie}/edit', 'pages::admin.movies.form')->name('movies.edit');

        Route::livewire('/halls', 'pages::admin.halls.index')->name('halls.index');
        Route::livewire('/halls/create', 'pages::admin.halls.form')->name('halls.create');
        Route::livewire('/halls/{hall}/edit', 'pages::admin.halls.form')->name('halls.edit');
    });

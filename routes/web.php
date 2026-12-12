<?php

use App\Http\Controllers\Auth\SignInController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\RsvpController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/sign-in', [SignInController::class, 'create'])->name('login');
    Route::post('/sign-in', [SignInController::class, 'store'])->middleware('throttle:10,1')->name('login.send');
});
Route::get('/sign-in/{user}', [SignInController::class, 'link'])->name('login.link');

Route::middleware('auth')->group(function () {
    Route::post('/sign-out', [SignInController::class, 'destroy'])->name('logout');

    Route::get('/', [EventController::class, 'index'])->name('calendar');
    Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::post('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::get('/events/{event}/cover', [EventController::class, 'cover'])->name('events.cover');
    Route::put('/events/{event}/rsvp', [RsvpController::class, 'update'])->name('events.rsvp');

    Route::get('/people/{person}', [PersonController::class, 'show'])->name('people.show');
    Route::get('/people/{person}/tree', [PersonController::class, 'tree'])->name('people.tree');
    Route::post('/people/{person}/relatives', [PersonController::class, 'link'])->name('people.relatives.store');
    Route::delete('/people/{person}/relatives', [PersonController::class, 'unlink'])->name('people.relatives.destroy');
});

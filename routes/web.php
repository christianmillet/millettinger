<?php

use App\Http\Controllers\AddPersonController;
use App\Http\Controllers\Auth\SignInController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\RsvpController;
use App\Http\Controllers\TribeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/sign-in', [SignInController::class, 'create'])->name('login');
    Route::post('/sign-in', [SignInController::class, 'store'])->middleware('throttle:10,1')->name('login.send');
});
Route::get('/sign-in/{user}', [SignInController::class, 'link'])->name('login.link');
Route::get('/invite/{event}/{user}', [InvitationController::class, 'open'])->name('invite.open');

Route::middleware('auth')->group(function () {
    Route::post('/sign-out', [SignInController::class, 'destroy'])->name('logout');

    Route::get('/', HomeController::class)->name('home');

    // Calendar & events
    Route::get('/calendar', [EventController::class, 'index'])->name('calendar');
    Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::post('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::get('/events/{event}/cover', [EventController::class, 'cover'])->name('events.cover');
    Route::post('/events/{event}/invitations', [InvitationController::class, 'send'])->name('events.invitations');
    Route::put('/events/{event}/rsvp', [RsvpController::class, 'update'])->name('events.rsvp');

    // Family & people
    Route::get('/family', [FamilyController::class, 'index'])->name('family');
    Route::get('/me', [PersonController::class, 'me'])->name('me');
    Route::get('/people/add', [AddPersonController::class, 'create'])->name('people.add');
    Route::post('/people/add', [AddPersonController::class, 'store'])->name('people.add.store');
    Route::get('/people/{person}', [PersonController::class, 'show'])->name('people.show');
    Route::get('/people/{person}/tree', [PersonController::class, 'tree'])->name('people.tree');
    Route::get('/people/{person}/edit', [PersonController::class, 'edit'])->name('people.edit');
    Route::post('/people/{person}', [PersonController::class, 'update'])->name('people.update');
    Route::get('/people/{person}/avatar', [PersonController::class, 'avatar'])->name('people.avatar');
    Route::post('/people/{person}/relatives', [PersonController::class, 'link'])->name('people.relatives.store');
    Route::delete('/people/{person}/relatives', [PersonController::class, 'unlink'])->name('people.relatives.destroy');

    // Tribes
    Route::get('/tribes', [TribeController::class, 'index'])->name('tribes');
    Route::post('/tribes', [TribeController::class, 'store'])->name('tribes.store');
    Route::get('/tribes/{tribe}', [TribeController::class, 'show'])->name('tribes.show');
    Route::post('/tribes/{tribe}', [TribeController::class, 'update'])->name('tribes.update');
    Route::get('/tribes/{tribe}/cover', [TribeController::class, 'cover'])->name('tribes.cover');
    Route::post('/tribes/{tribe}/members', [TribeController::class, 'addMembers'])->name('tribes.members.store');
    Route::delete('/tribes/{tribe}/members/{person}', [TribeController::class, 'removeMember'])->name('tribes.members.destroy');
    Route::post('/tribes/{tribe}/related', [TribeController::class, 'relate'])->name('tribes.related.store');
    Route::delete('/tribes/{tribe}/related/{other}', [TribeController::class, 'unrelate'])->name('tribes.related.destroy');

    // Photos
    Route::get('/photos', [PhotoController::class, 'index'])->name('photos');
    Route::post('/photos', [PhotoController::class, 'store'])->name('photos.store');
    Route::get('/photos/{photo}', [PhotoController::class, 'show'])->whereNumber('photo')->name('photos.show');
    Route::patch('/photos/{photo}', [PhotoController::class, 'update'])->name('photos.update');
    Route::delete('/photos/{photo}', [PhotoController::class, 'destroy'])->name('photos.destroy');
    Route::get('/photos/{photo}/file/{variant?}', [PhotoController::class, 'file'])->whereIn('variant', ['thumb'])->name('photos.file');

    // Comments
    Route::post('/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
});

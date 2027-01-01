<?php

use App\Http\Controllers\AddPersonController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\SignInController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MomentController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PetController;
use App\Http\Controllers\PhotoBatchController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RsvpController;
use App\Http\Controllers\TribeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/sign-in', [SignInController::class, 'create'])->name('login');
    Route::post('/sign-in', [SignInController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
});
Route::post('/sign-in/link', [SignInController::class, 'send'])->middleware('throttle:10,1')->name('login.send');
Route::get('/sign-in/{user}', [SignInController::class, 'link'])->name('login.link');
Route::get('/invite/{event}/{user}', [InvitationController::class, 'open'])->name('invite.open');

Route::middleware('auth')->group(function () {
    Route::post('/sign-out', [SignInController::class, 'destroy'])->name('logout');
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');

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

    // The event album: cover, chapters, hearts, slideshow
    Route::get('/events/{event}/album', [AlbumController::class, 'show'])->name('events.album');
    Route::get('/events/{event}/slideshow', [AlbumController::class, 'slideshow'])->name('events.slideshow');
    Route::post('/events/{event}/album/cover', [AlbumController::class, 'cover'])->name('events.album.cover');
    Route::post('/events/{event}/chapters', [AlbumController::class, 'storeChapter'])->name('chapters.store');
    Route::patch('/events/{event}/chapters/{chapter}', [AlbumController::class, 'updateChapter'])->name('chapters.update');
    Route::post('/events/{event}/chapters/{chapter}/move', [AlbumController::class, 'moveChapter'])->name('chapters.move');
    Route::delete('/events/{event}/chapters/{chapter}', [AlbumController::class, 'destroyChapter'])->name('chapters.destroy');

    // Sorting a pile of photos before (or after) it is in the album
    Route::post('/events/{event}/batches', [PhotoBatchController::class, 'store'])->name('batches.store');
    Route::get('/batches/{batch}', [PhotoBatchController::class, 'show'])->name('batches.show');
    Route::post('/batches/{batch}/photos', [PhotoBatchController::class, 'add'])->name('batches.add');
    Route::post('/batches/{batch}/sort', [PhotoBatchController::class, 'sort'])->name('batches.sort');
    Route::post('/batches/{batch}/look', [PhotoBatchController::class, 'look'])->name('batches.look');
    Route::post('/batches/{batch}/arrange', [PhotoBatchController::class, 'arrange'])->name('batches.arrange');
    Route::put('/batches/{batch}', [PhotoBatchController::class, 'publish'])->name('batches.publish');
    Route::delete('/batches/{batch}', [PhotoBatchController::class, 'destroy'])->name('batches.destroy');

    // Family & people
    Route::get('/family', [FamilyController::class, 'index'])->name('family');
    Route::get('/me', [PersonController::class, 'me'])->name('me');
    Route::get('/people/add', [AddPersonController::class, 'create'])->name('people.add');
    Route::post('/people/add', [AddPersonController::class, 'store'])->name('people.add.store');
    Route::get('/people/add/hints', [AddPersonController::class, 'hints'])->name('people.add.hints');
    Route::get('/people/{person}', [PersonController::class, 'show'])->name('people.show');
    Route::get('/people/{person}/tree', [PersonController::class, 'tree'])->name('people.tree');
    Route::get('/people/{person}/edit', [PersonController::class, 'edit'])->name('people.edit');
    Route::post('/people/{person}', [PersonController::class, 'update'])->name('people.update');
    Route::get('/people/{person}/avatar', [PersonController::class, 'avatar'])->name('people.avatar');
    Route::post('/people/{person}/relatives', [PersonController::class, 'link'])->name('people.relatives.store');
    Route::delete('/people/{person}/relatives', [PersonController::class, 'unlink'])->name('people.relatives.destroy');
    Route::get('/people/{person}/hints', [PersonController::class, 'hints'])->name('people.hints');
    Route::delete('/people/{person}/hints', [PersonController::class, 'dismissHint'])->name('people.hints.dismiss');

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

    // Memories: moments and past events in one stream
    Route::get('/memories', [MomentController::class, 'index'])->name('memories');
    Route::get('/memories/add', [MomentController::class, 'create'])->name('memories.create');
    Route::post('/memories', [MomentController::class, 'store'])->name('memories.store');
    Route::get('/memories/review', [ReviewController::class, 'index'])->name('review');
    Route::post('/memories/review/{photo}/release', [ReviewController::class, 'release'])->name('review.release');
    Route::delete('/memories/review/{photo}', [ReviewController::class, 'remove'])->name('review.remove');
    Route::get('/memories/{moment}', [MomentController::class, 'show'])->whereNumber('moment')->name('memories.show');
    Route::get('/memories/{moment}/edit', [MomentController::class, 'edit'])->name('memories.edit');
    Route::post('/memories/{moment}', [MomentController::class, 'update'])->name('memories.update');
    Route::delete('/memories/{moment}', [MomentController::class, 'destroy'])->name('memories.destroy');
    Route::post('/memories/{moment}/photos', [MomentController::class, 'photos'])->name('memories.photos');
    Route::delete('/memories/{moment}/people/{person}', [MomentController::class, 'untag'])->name('memories.untag');

    // Pets: a household's, with a small page and story, off the tree
    Route::get('/pets/add', [PetController::class, 'create'])->name('pets.create');
    Route::post('/pets', [PetController::class, 'store'])->name('pets.store');
    Route::get('/pets/{pet}', [PetController::class, 'show'])->name('pets.show');
    Route::get('/pets/{pet}/edit', [PetController::class, 'edit'])->name('pets.edit');
    Route::post('/pets/{pet}', [PetController::class, 'update'])->name('pets.update');
    Route::get('/pets/{pet}/avatar', [PetController::class, 'avatar'])->name('pets.avatar');

    // Photos (event albums; Memories is the front door now)
    Route::get('/photos', [PhotoController::class, 'index'])->name('photos');
    Route::post('/photos', [PhotoController::class, 'store'])->name('photos.store');
    Route::get('/photos/{photo}', [PhotoController::class, 'show'])->whereNumber('photo')->name('photos.show');
    Route::patch('/photos/{photo}', [PhotoController::class, 'update'])->name('photos.update');
    Route::delete('/photos/{photo}', [PhotoController::class, 'destroy'])->name('photos.destroy');
    Route::get('/photos/{photo}/details', [PhotoController::class, 'details'])->name('photos.details');
    Route::post('/photos/{photo}/heart', [PhotoController::class, 'heart'])->name('photos.heart');
    Route::post('/photos/{photo}/hide', [PhotoController::class, 'hide'])->name('photos.hide');
    Route::delete('/photos/{photo}/hide', [PhotoController::class, 'unhide'])->name('photos.unhide');
    Route::get('/photos/{photo}/file/{variant?}', [PhotoController::class, 'file'])->whereIn('variant', ['thumb'])->name('photos.file');

    // Comments
    Route::post('/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
});

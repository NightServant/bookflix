<?php

use App\Http\Controllers\CoverController;
use App\Http\Controllers\ExportDownloadController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\PublishController;
use App\Http\Controllers\RecommendationFeedbackController;
use App\Http\Middleware\LimitRequestBody;
use App\Library\ExportStorage;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'show'])->name('landing');

// The privacy policy and the terms: public, on the landing layout (resources/views/legal).
Route::view('privacy', 'legal.privacy')->name('legal.privacy');
Route::view('terms', 'legal.terms')->name('legal.terms');

// Free apps that open a reader's files (Task 7.6, P7-R10): public, on the landing layout.
Route::view('help/reading-apps', 'help.reading-apps')->name('help.reading-apps');

// "Publish on Bookflix" (Task 9.9): a creator's application, public. The POST has no name of its own (two routes with one name cannot be cached);
// it is five an hour per address, and a page of text at most.
Route::get('publish', [PublishController::class, 'show'])->name('publish');
Route::post('publish', [PublishController::class, 'store'])->middleware(['throttle:publish-applications', LimitRequestBody::class.':256']);
Route::get('publish/thanks', [PublishController::class, 'thanks'])->name('publish.thanks');

// Public on purpose: the landing page's three.js book textures a cover for guests too, and every cover on a page comes through here (every
// source caches its covers, P6-R20; see Media::displayCover), hence the roomy limit. A public cover is kept by the CDN (P6-R22). Still not
// an open proxy (see the controller).
Route::get('covers/{media}', [CoverController::class, 'show'])->middleware('throttle:600,1')->name('covers.show');

// A story page is public (D2-25, P6-R5): guests read it at 120 views a minute per address, signed-in readers without a limit. `reader` still sends a
// signed-in admin to the admin side. Nothing on the page re-runs `auth` on a Livewire update, so every action on it checks its own caller.
Route::livewire('stories/{slug}', 'pages::stories.show')->middleware(['reader', 'throttle:story-guest'])->name('stories.show');

Route::middleware(['auth', 'verified', 'reader'])->group(function () {
    // The one page a reader who has not onboarded is sent away from; everything else stays open to them (see EnsureOnboarded).
    Route::livewire('home', 'pages::home.index')->middleware('onboarded')->name('home');
    Route::livewire('onboarding', 'pages::onboarding.index')->name('onboarding');
    Route::livewire('search', 'pages::search.index')->name('search');
    // Always routed for a reader; with AI off it says so and points to Search (P11-R20).
    Route::livewire('assistant', 'pages::assistant.index')->name('assistant');
    // The same page, its main column showing the reader's daily and weekly AI limits instead of a chat.
    Route::livewire('assistant/usage', 'pages::assistant.index')->name('assistant.usage');
    Route::livewire('assistant/{conversation}', 'pages::assistant.index')->name('assistant.show')->whereUlid('conversation');
    Route::livewire('discover', 'pages::discover.index')->name('discover');
    Route::livewire('explore', 'pages::explore.index')->name('explore.index');
    Route::livewire('explore/{code}', 'pages::explore.show')->name('explore.show')->where('code', '[0-9]{3}(\.[0-9]+)?');
    Route::livewire('series/{slug}', 'pages::series.show')->name('series.show');
    Route::livewire('library', 'pages::library.index')->name('library.index');
    Route::livewire('library/upload', 'pages::library.upload')->name('library.upload');
    Route::livewire('collections', 'pages::collections.index')->name('collections.index');
    Route::livewire('collections/{slug}', 'pages::collections.show')->name('collections.show')->where('slug', '[a-z0-9-]+');
    Route::livewire('history', 'pages::history.index')->name('history.index');
    // The reader's own profile: there is no profile of anyone else, so the page takes no id (see P10-R19 in the Phase 10 ledger).
    Route::livewire('profile', 'pages::profile.show')->name('profile.show');

    // The no-JS way to add a story; the pages add through the `library-add` browser event (see <livewire:library-listener>). Own throttle bucket, so it shares nothing with the other numeric throttles.
    Route::post('library', [LibraryController::class, 'store'])->middleware(['throttle:60,1,library', LimitRequestBody::class.':8'])->name('library.store');

    // What Home reports about its tiles (a click, tiles in view, "Not interested" and its undo), sent in the background; they answer 204 and ignore ids that are not the reader's.
    Route::prefix('recommendations')->middleware(['throttle:120,1,recommendations', LimitRequestBody::class.':8'])->controller(RecommendationFeedbackController::class)->group(function () {
        Route::post('click', 'click')->name('recommendations.click');
        Route::post('impressions', 'impressions')->name('recommendations.impressions');
        Route::post('{recommendation}/dismiss', 'dismiss')->where('recommendation', '[0-9]{1,18}')->name('recommendations.dismiss');
        Route::delete('{recommendation}/dismiss', 'undo')->where('recommendation', '[0-9]{1,18}')->name('recommendations.undo');
    });
});

// A reader's data export: signed (24 hours), their own account only. The file name is a ULID by the route, so it can never be a path. Its own throttle bucket, like library.store.
Route::get('exports/{user}/{file}', [ExportDownloadController::class, 'show'])
    ->middleware(['auth', 'reader', 'signed', 'throttle:30,1,exports'])
    ->where(['user' => '[0-9]+', 'file' => ExportStorage::FILE_PATTERN])
    ->name('exports.download');

require __DIR__.'/reader.php';
require __DIR__.'/settings.php';
require __DIR__.'/admin.php';

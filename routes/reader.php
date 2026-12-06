<?php

use App\Http\Controllers\Reader\PageController;
use App\Http\Controllers\Reader\ProgressController;
use App\Http\Controllers\Reader\StreamContentController;
use App\Http\Middleware\LimitRequestBody;
use Illuminate\Support\Facades\Route;

// Guests may read too (P7-R13), so the file, the comic pages and the reader page have no `auth`: the controllers and the page ask ContentAccessGate,
// which allows a guest only a verified public-domain file. A signed-in account still needs a verified email (`verified.signed-in`) and an admin is
// still sent away (`reader`, which passes guests). Saving a place stays signed-in only.

// The file itself, for the reader's own browser: signed (10 minutes) and bound to the signed-in reader, or to a guest's session. pdf.js asks for
// many ranges, hence the roomy limiter (a guest's is per address, `bookflix.reader.guest_per_minute`).
Route::get('reader/stream/{source}', StreamContentController::class)
    ->middleware(['verified.signed-in', 'reader', 'signed:relative', 'throttle:reader-stream'])
    ->whereNumber('source')
    ->name('reader.stream');

// One page of a comic, streamed out of its zip: the same signature, binding and limiter as the stream route.
Route::get('reader/{source}/page/{page}', PageController::class)
    ->middleware(['verified.signed-in', 'reader', 'signed:relative', 'throttle:reader-stream'])
    ->whereNumber(['source', 'page'])
    ->name('reader.page');

// The reader's place, saved while they read (and by a beacon as the tab closes): their own bucket, per person.
Route::post('reader/{source}/progress', ProgressController::class)
    ->middleware(['auth', 'verified', 'reader', 'throttle:reader-progress', LimitRequestBody::class.':8'])
    ->whereNumber('source')
    ->name('reader.progress');

// The reader itself: a full-screen page of its own, one engine per format. A guest with nothing they may read here is sent to sign in.
Route::livewire('read/{slug}', 'pages::reader.show')
    ->middleware(['verified.signed-in', 'reader'])
    ->name('reader.show');

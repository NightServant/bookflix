<?php

use App\Http\Middleware\SendAdminsToAdminSettings;
use Illuminate\Support\Facades\Route;

/*
 * Settings is one page (A3): `/settings`, its sections profile, reading, privacy, security and account, each the old page's Livewire component
 * embedded (P4-R1). The page shows each account the sections it may use, and each section checks the account again on every request (boot()).
 * The old URLs keep their names and redirect to their section, inside the middleware groups they had, so a guest, an unverified reader and an
 * admin get the same answer from them as before (P4-R8). Security no longer sits behind password.confirm: its actions ask for the password in
 * a dialog, and the server keeps the same freshness rule (RequiresRecentPassword).
 */
Route::middleware(['auth'])->group(function () {
    // An admin's settings are the admin settings page (P5-R5): these two send an admin there.
    Route::livewire('settings', 'pages::settings.index')->middleware(SendAdminsToAdminSettings::class)->name('settings.edit');

    Route::redirect('settings/profile', '/settings#profile')->middleware(SendAdminsToAdminSettings::class)->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Reading preferences and the data export are a reader's; an admin keeps the profile, security and account sections.
    Route::middleware('reader')->group(function () {
        Route::redirect('settings/preferences', '/settings#reading')->name('preferences.edit');
        Route::redirect('settings/privacy', '/settings#privacy')->name('privacy.edit');
    });

    Route::redirect('settings/security', '/settings#security')->name('security.edit');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('settings.edit').'#security',
        'manage' => route('settings.edit').'#security',
    ]);
})->name('well-known.passkeys');

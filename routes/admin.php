<?php

use App\Http\Controllers\Admin\LicenseAgreementController;
use App\Http\Controllers\Reader\PreviewContentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:access-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('/', 'pages::admin.index')->name('index');
        Route::livewire('providers', 'pages::admin.providers.index')->name('providers');
        Route::livewire('media', 'pages::admin.media.index')->name('media.index');
        Route::livewire('media/{media}', 'pages::admin.media.edit')->name('media.edit');
        Route::livewire('duplicates', 'pages::admin.duplicates.index')->name('duplicates');
        Route::livewire('classifications', 'pages::admin.classifications.index')->name('classifications');
        Route::livewire('staff-picks', 'pages::admin.staff-picks.index')->name('staff-picks');
        Route::livewire('content', 'pages::admin.content.index')->name('content');
        // A file opened from the admin page before it is verified: signed (10 minutes), never a reader's own upload (see ContentAccessGate::preview).
        Route::get('content/{source}/preview', PreviewContentController::class)->middleware('signed:relative')->whereNumber('source')->name('content.preview');
        Route::livewire('applications', 'pages::admin.applications.index')->name('applications');
        Route::livewire('licenses', 'pages::admin.licenses.index')->name('licenses');
        // A signed agreement: a short-lived address made for one admin, like a file preview.
        Route::get('licenses/{license}/agreement', LicenseAgreementController::class)->middleware('signed:relative')->whereNumber('license')->name('licenses.agreement');
        Route::livewire('models', 'pages::admin.models.index')->name('models');
        Route::livewire('models/compare/{name?}', 'pages::admin.models.compare')->name('models.compare');
        Route::livewire('users', 'pages::admin.users.index')->name('users');
        Route::livewire('reports', 'pages::admin.moderation.index')->name('moderation');
        // The admin's own settings (A6): the name, a read-only email and the reader settings' Security section.
        Route::livewire('settings', 'pages::admin.settings')->name('settings');
    });

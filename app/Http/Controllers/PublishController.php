<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCreatorApplicationRequest;
use App\Models\CreatorApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;

/**
 * "Publish on Bookflix": a creator says what they made and which rights they hold, and an admin reads it (Admin › Catalog › Applications). Nothing is
 * mailed and no account is needed.
 */
class PublishController extends Controller
{
    /**
     * Not stored by the browser, so the back button from the thank-you page shows an empty form and not what was sent.
     */
    public function show(): Response
    {
        return response()->view('publish.show')->header('Cache-Control', 'no-store, private');
    }

    public function store(StoreCreatorApplicationRequest $request): RedirectResponse
    {
        CreatorApplication::create(Arr::except($request->validated(), 'confirm'));

        return redirect()->route('publish.thanks')->with('application_received', true);
    }

    /**
     * Shown once, right after sending: opened any other way, it leads back to the form.
     */
    public function thanks(): Response|RedirectResponse
    {
        if (! session('application_received')) {
            return redirect()->route('publish');
        }

        return response()->view('publish.thanks')->header('Cache-Control', 'no-store, private');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentLicense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Hands an admin the signed agreement behind a licence, as a download. The address is signed, short-lived and names the admin it was made for, so a
 * copied one is of no use to anyone else.
 */
class LicenseAgreementController extends Controller
{
    public function __invoke(Request $request, ContentLicense $license): StreamedResponse
    {
        abort_unless((string) $request->query('user') === (string) $request->user()->id, 403);

        $disk = Storage::disk((string) config('bookflix.licensing.disk'));

        abort_if($license->agreement_path === null || ! $disk->exists($license->agreement_path), 404);

        return $disk->download($license->agreement_path, "licence-{$license->id}-agreement.pdf", [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

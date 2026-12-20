<?php

namespace App\Http\Controllers;

use App\Jobs\ExportPublicationsJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Hands a publication export to the user who made it, and to nobody else.
 *
 * The file is looked up only in the signed-in user's own folder, so another
 * user's file name gets a 404 rather than their data. The permission is checked
 * again because it may have been withdrawn since the export was made.
 */
class PublicationExportDownloadController extends Controller
{
    public function __invoke(Request $request, string $file): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user?->can(ExportPublicationsJob::PERMISSION), 403);

        // A bare file name only: no folders, no "..".
        abort_unless(preg_match('/^[A-Za-z0-9_\-]+\.xlsx$/', $file) === 1, 404);

        $path = ExportPublicationsJob::directoryFor($user) . '/' . $file;
        $disk = Storage::disk(ExportPublicationsJob::DISK);

        abort_unless($disk->exists($path), 404);

        return $disk->download($path, $file);
    }
}

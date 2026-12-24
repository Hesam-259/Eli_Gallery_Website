<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    /**
     * Serve public media from the private disk. Only whitelisted public folders are exposed.
     * Support attachments are NOT served here; they require authentication.
     */
    public function show(string $path)
    {
        $path = str_replace(['..', '\\'], '', $path);
        $allowedDirs = ['products/', 'content/', 'posts/', 'banners/', 'categories/'];
        $allowed = false;
        foreach ($allowedDirs as $dir) {
            if (str_starts_with($path, $dir)) {
                $allowed = true;
            }
        }
        abort_unless($allowed && preg_match('/^[A-Za-z0-9_\-\/.]+$/', $path), 404);

        $disk = Storage::disk('media');
        abort_unless($disk->exists($path), 404);

        $mime = $disk->mimeType($path) ?: 'application/octet-stream';
        abort_unless(str_starts_with($mime, 'image/'), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=2592000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

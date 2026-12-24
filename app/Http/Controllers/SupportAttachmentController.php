<?php

namespace App\Http\Controllers;

use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SupportAttachmentController extends Controller
{
    /**
     * Download a private support attachment. Customers may only access files from
     * their own conversations. Administrators need the support view permission.
     */
    public function download(Request $request, SupportMessage $message)
    {
        $user = $request->user();
        abort_unless($user, 403);

        $conversation = $message->conversation;
        abort_unless($conversation, 404);

        $isOwner = (int) $conversation->user_id === (int) $user->id;
        $isSupportAdmin = $user->isAdmin() && $user->hasPermission('support.view');
        abort_unless($isOwner || $isSupportAdmin, 403);
        abort_if($message->is_internal_note && ! $isSupportAdmin, 404);
        abort_unless($message->attachment_path, 404);

        // Only allow stored support attachments.
        $path = (string) $message->attachment_path;
        abort_unless(str_starts_with($path, 'support/') && ! str_contains($path, '..') && preg_match('#^support/[A-Za-z0-9_\-/\.]+$#', $path), 404);

        $disk = Storage::disk('media');
        abort_unless($disk->exists($path), 404);

        $mime = (string) ($message->attachment_mime ?: $disk->mimeType($path) ?: 'application/octet-stream');
        $allowed = array_merge((array) config('eli.uploads.attachment_mimes'), ['application/octet-stream']);
        abort_unless(in_array($mime, $allowed, true), 404);

        $name = preg_replace('/[^\p{L}\p{N}._\- ]/u', '', (string) ($message->attachment_name ?: 'attachment')) ?: 'attachment';
        $name = mb_substr($name, 0, 120);

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.addcslashes($name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}

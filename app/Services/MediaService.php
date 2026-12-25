<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaService
{
    private const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /**
     * Validate and store an uploaded image in the private media disk with a random name.
     * Images are decoded and re-encoded through GD so embedded payloads and metadata are stripped.
     */
    public function storeImage(UploadedFile $file, string $directory = 'products'): string
    {
        $this->assertUpload($file);
        $mime = $this->realMime($file);
        if (! in_array($mime, config('eli.uploads.allowed_mimes'), true)) {
            throw ValidationException::withMessages(['file' => 'فقط تصاویر JPG، PNG یا WebP مجاز هستند.']);
        }
        $this->assertImage($file);

        return $this->processImage($file, $mime, $directory);
    }

    /**
     * Store a support attachment (image or PDF).
     *
     * @return array{path:string,name:string,mime:string}
     */
    public function storeAttachment(UploadedFile $file): array
    {
        $this->assertUpload($file);
        $mime = $this->realMime($file);
        if (! in_array($mime, config('eli.uploads.attachment_mimes'), true)) {
            throw ValidationException::withMessages(['attachment' => 'فقط تصویر یا PDF مجاز است.']);
        }
        if ($mime === 'application/pdf') {
            $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 5);
            if ($head !== '%PDF-') {
                throw ValidationException::withMessages(['attachment' => 'فایل PDF معتبر نیست.']);
            }
            $path = 'support/'.Str::random(32).'.pdf';
            $stored = Storage::disk('media')->put($path, (string) file_get_contents($file->getRealPath()));
            if (! $stored) {
                // Never return a path that was not actually written.
                throw ValidationException::withMessages(['attachment' => 'ذخیره فایل ناموفق بود. دسترسی پوشه storage را بررسی کنید.']);
            }
        } else {
            $this->assertImage($file);
            $path = $this->processImage($file, $mime, 'support');
        }

        $original = preg_replace('/[^\p{L}\p{N}._\- ]/u', '', $file->getClientOriginalName()) ?: 'attachment';

        return ['path' => $path, 'name' => mb_substr($original, 0, 120), 'mime' => $mime];
    }

    public function delete(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'images/')) {
            Storage::disk('media')->delete($path);
        }
    }

    private function assertUpload(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'آپلود فایل ناموفق بود.']);
        }
        $maxKb = (int) config('eli.uploads.max_kb', 4096);
        if ($file->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages(['file' => 'حجم فایل حداکثر '.$maxKb.' کیلوبایت است.']);
        }
    }

    private function realMime(UploadedFile $file): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) $finfo->file($file->getRealPath());
    }

    private function assertImage(UploadedFile $file): void
    {
        $info = @getimagesize($file->getRealPath());
        if (! $info || empty($info[0]) || empty($info[1])) {
            throw ValidationException::withMessages(['file' => 'فایل ارسال شده تصویر معتبر نیست.']);
        }
        // Limit total pixel count, not just each side: an 8000x8000 image needs
        // roughly 190MB in GD and can exhaust shared-hosting memory during decode.
        $maxSide = 6000;
        $maxPixels = 25_000_000; // e.g. 5000x5000
        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width > $maxSide || $height > $maxSide || ($width * $height) > $maxPixels) {
            throw ValidationException::withMessages(['file' => 'ابعاد یا تعداد پیکسل‌های تصویر بیش از حد مجاز است.']);
        }
    }

    private function processImage(UploadedFile $file, string $mime, string $directory): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $source) {
            throw ValidationException::withMessages(['file' => 'پردازش تصویر ناموفق بود.']);
        }
        $w = imagesx($source);
        $h = imagesy($source);
        $max = 1600;
        if ($w > $max || $h > $max) {
            $ratio = min($max / $w, $max / $h);
            $nw = max(1, (int) round($w * $ratio));
            $nh = max(1, (int) round($h * $ratio));
            $resized = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($resized, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($source);
            $source = $resized;
        }
        $quality = (int) config('eli.uploads.image_quality', 82);
        $ext = self::MIME_EXT[$mime] ?? 'jpg';
        $tmp = tempnam(sys_get_temp_dir(), 'eli');
        if ($ext === 'png') {
            imagepng($source, $tmp, 8);
        } elseif ($ext === 'webp' && function_exists('imagewebp')) {
            imagewebp($source, $tmp, $quality);
        } else {
            $ext = 'jpg';
            imagejpeg($source, $tmp, $quality);
        }
        imagedestroy($source);

        $path = $directory.'/'.Str::random(32).'.'.$ext;
        $ok = Storage::disk('media')->put($path, (string) file_get_contents($tmp));
        @unlink($tmp);
        if (! $ok) {
            throw ValidationException::withMessages(['file' => 'ذخیره فایل ناموفق بود. دسترسی پوشه storage را بررسی کنید.']);
        }

        return $path;
    }
}

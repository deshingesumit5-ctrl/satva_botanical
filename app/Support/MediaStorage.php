<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Resolves uploaded file storage consistently across local public disk and production S3.
 */
class MediaStorage
{
    /**
     * Active disk for user-uploaded media and documents.
     */
    public static function disk(): string
    {
        return config('filesystems.default') === 's3' ? 's3' : 'public';
    }

    /**
     * Store an uploaded file on the configured upload disk.
     */
    public static function store(UploadedFile $file, string $directory): string
    {
        return $file->store($directory, self::disk());
    }

    /**
     * Generate a browser-accessible URL for a stored upload (signed URL when using private S3).
     */
    public static function url(?string $path, int $minutes = 60): ?string
    {
        if (!$path) {
            return null;
        }

        $disk = self::disk();
        if ($disk === 's3') {
            try {
                return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes($minutes));
            } catch (\Throwable) {
                return Storage::disk('s3')->url($path);
            }
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * Check whether an uploaded file exists on the configured upload disk.
     */
    public static function exists(?string $path): bool
    {
        if (!$path) {
            return false;
        }

        return Storage::disk(self::disk())->exists($path);
    }

    /**
     * Stream a file download from the configured upload disk.
     */
    public static function download(string $path, ?string $name = null)
    {
        return Storage::disk(self::disk())->download($path, $name);
    }
}

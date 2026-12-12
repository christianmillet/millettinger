<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Stores an upload privately with a thumbnail beside it, the way
 * TrojanConnect's PhotoUploadService does (there the sizes are made by a
 * queued job; here one thumbnail is made on upload, which is plenty for a
 * family's albums).
 */
class PhotoStore
{
    public const DISK = 'local';

    private const THUMB_EDGE = 640;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function store(UploadedFile $file, ?User $uploader, array $attributes = []): Photo
    {
        $base = 'photos/'.now()->format('Y/m').'/'.Str::ulid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $path = "{$base}.{$ext}";

        $disk = Storage::disk(self::DISK);
        $disk->putFileAs(dirname($path), $file, basename($path));
        $mime = (string) $file->getMimeType();

        // A clip is kept as it came; the page plays it in a video tag.
        if (str_starts_with($mime, 'video/')) {
            return Photo::create([
                ...$attributes,
                'kind' => 'video',
                'mime' => $mime,
                'uploaded_by' => $uploader?->id,
                'disk' => self::DISK,
                'path' => $path,
            ]);
        }

        $image = (new ImageManager(new Driver))->read($file->getRealPath())->orient();
        [$width, $height] = [$image->width(), $image->height()];
        $thumbPath = "{$base}-thumb.jpg";
        $disk->put($thumbPath, (string) $image->scaleDown(self::THUMB_EDGE, self::THUMB_EDGE)->toJpeg(82));

        return Photo::create([
            ...$attributes,
            'kind' => 'photo',
            'mime' => $mime,
            'uploaded_by' => $uploader?->id,
            'disk' => self::DISK,
            'path' => $path,
            'thumb_path' => $thumbPath,
            'width' => $width,
            'height' => $height,
        ]);
    }

    public function delete(Photo $photo): void
    {
        Storage::disk($photo->disk)->delete(array_filter([$photo->path, $photo->thumb_path]));
        $photo->delete();
    }
}

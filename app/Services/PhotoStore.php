<?php

namespace App\Services;

use App\Enums\Screening;
use App\Models\Photo;
use App\Models\User;
use App\Services\PhotoFilter\PhotoFilter;
use App\Support\PhotoSense;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Stores an upload privately with a thumbnail beside it, the way
 * TrojanConnect's PhotoUploadService does (there the sizes are made by a
 * queued job; here one thumbnail is made on upload, which is plenty for a
 * family's albums). Every upload goes through the image filter first; a
 * flagged one is kept but held, and never shown until a host releases it.
 */
class PhotoStore
{
    public function __construct(private readonly PhotoFilter $filter) {}

    public const DISK = 'local';

    private const THUMB_EDGE = 640;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $draft  Kept for its uploader to sort first; what the filter said is acted on when it goes in the album.
     */
    public function store(UploadedFile $file, ?User $uploader, array $attributes = [], bool $draft = false): Photo
    {
        // A phone's full-size photo takes far more room open than on disk.
        ini_set('memory_limit', '1G');
        $file = $this->readable($file);
        $base = 'photos/'.now()->format('Y/m').'/'.Str::ulid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $path = "{$base}.{$ext}";

        $disk = Storage::disk(self::DISK);
        $disk->putFileAs(dirname($path), $file, basename($path));
        $mime = (string) $file->getMimeType();
        $verdict = $this->filter->check($disk->path($path), $mime);
        $attributes = [
            ...$attributes,
            'screening' => $draft ? Screening::Draft : ($verdict->held ? Screening::Held : Screening::Clear),
            'screening_note' => $verdict->note,
        ];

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
        $thumb = (string) $image->scaleDown(self::THUMB_EDGE, self::THUMB_EDGE)->toJpeg(82);
        $disk->put($thumbPath, $thumb);

        return Photo::create([
            ...$attributes,
            ...($draft ? PhotoSense::measure($thumb) ?? [] : []),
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

    /**
     * iPhone photos copied straight from a Mac arrive as HEIC, which neither
     * browsers nor this server's image library can show. macOS converts them
     * itself, keeping the time taken.
     */
    private function readable(UploadedFile $file): UploadedFile
    {
        if (! in_array($file->getMimeType(), ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'], true)) {
            return $file;
        }
        $jpeg = tempnam(sys_get_temp_dir(), 'heic').'.jpg';
        $done = rescue(fn () => Process::timeout(60)->run(['sips', '-s', 'format', 'jpeg', $file->getRealPath(), '--out', $jpeg])->successful(), false, false);
        if (! $done || ! is_file($jpeg) || ! filesize($jpeg)) {
            throw ValidationException::withMessages(['photos' => 'This one is in Apple’s HEIC format and couldn’t be converted. Save it as a JPEG and try again.']);
        }

        return new UploadedFile($jpeg, pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.jpg', 'image/jpeg', test: true);
    }

    public function delete(Photo $photo): void
    {
        Storage::disk($photo->disk)->delete(array_filter([$photo->path, $photo->thumb_path]));
        $photo->delete();
    }
}

<?php

namespace App\Support;

use App\Services\PhotoFilter\PhotoFilter;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Profile pictures and covers (people, pets, events, tribes) go through the
 * image filter too. There is no host queue for them: a flagged picture is
 * simply turned away. With no automatic filter connected they are let
 * through, since a page's own picture is chosen by its owner or a host.
 */
class PictureCheck
{
    public static function ensure(?UploadedFile $file, string $field = 'avatar'): void
    {
        $filter = app(PhotoFilter::class);
        if (! $file || ! $filter->automatic()) {
            return;
        }
        if ($filter->check($file->getRealPath(), (string) $file->getMimeType())->held) {
            throw ValidationException::withMessages([$field => 'That picture didn’t pass the image filter. Try another one.']);
        }
    }
}

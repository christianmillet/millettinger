<?php

namespace App\Services\PhotoEye;

use App\Models\Chapter;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Support\Collection;

/**
 * Looks over a pile of photos and recommends: which to keep, which lead, and
 * which moment of the day each belongs to. Only ever a recommendation; the
 * person who brought the photos decides.
 *
 * @phpstan-type Look array{keep: bool, score: int, issues: list<string>, about: ?string, better: ?int, spotlight: bool}
 */
interface PhotoEye
{
    /** Whether Claude does the looking, rather than this server's own measurements. */
    public function sees(): bool;

    /**
     * @param  Collection<int, Photo>  $photos  Taken close together; near-identical ones are always in the same call.
     * @return array<int, Look> By photo id. "better" is the id of a better take of the same shot.
     */
    public function look(Collection $photos, Event $event): array;

    /**
     * @param  Collection<int, Photo>  $photos  The ones worth keeping, in the order taken, with their look.
     * @param  Collection<int, Chapter>  $chapters  The moments the album already has, with their photos.
     * @return array{moments: list<array{title: string, chapter_id: ?int, photos: list<int>}>, highlights: list<int>}
     */
    public function arrange(Collection $photos, Event $event, Collection $chapters, bool $mayAdd): array;
}

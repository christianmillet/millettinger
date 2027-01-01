<?php

namespace App\Services\PhotoEye;

use App\Models\Chapter;
use App\Models\Event;
use App\Models\Photo;
use App\Support\Highlights;
use App\Support\PhotoSense;
use Illuminate\Support\Collection;

/**
 * What the server can do on its own, with no Claude connected or when a call
 * fails: keep the sharpest of each burst, set aside the clearly blurry, and
 * put photos in the moment whose other photos were taken around then.
 */
class PlainEye implements PhotoEye
{
    /** Below this even the sharpest part is soft; ordinary party photos measure 2,000 and up. */
    private const BLURRY = 800;

    /** A photo joins a moment when one of its photos was taken within this many minutes. */
    private const NEAR = 30;

    public function sees(): bool
    {
        return false;
    }

    public function look(Collection $photos, Event $event): array
    {
        return PhotoSense::bursts($photos)->flatMap(function (Collection $burst) {
            $best = $burst->sortByDesc('sharpness')->first();

            return $burst->map(function (Photo $p) use ($best) {
                $blurry = $p->sharpness !== null && $p->sharpness < self::BLURRY;

                return [
                    'id' => $p->id,
                    'keep' => ! $blurry && $p->is($best),
                    'score' => $blurry ? 3 : 6,
                    'issues' => $blurry ? ['blurry'] : [],
                    'about' => null,
                    'better' => $p->is($best) ? null : $best->id,
                    'spotlight' => false,
                ];
            });
        })->mapWithKeys(fn (array $look) => [$look['id'] => collect($look)->except('id')->all()])->all();
    }

    public function arrange(Collection $photos, Event $event, Collection $chapters, bool $mayAdd): array
    {
        $moments = $photos->groupBy(fn (Photo $p) => $p->chapter_id ?? $this->nearest($p, $chapters) ?? 0);

        return [
            'moments' => $chapters->filter(fn (Chapter $c) => $moments->has($c->id))
                ->map(fn (Chapter $c) => ['title' => $c->title, 'chapter_id' => $c->id, 'photos' => $moments[$c->id]->pluck('id')->all()])
                ->values()->all(),
            'highlights' => $moments->flatMap(fn (Collection $mine) => Highlights::spread($mine->where('kind', 'photo'), 8)->pluck('id'))->values()->all(),
        ];
    }

    /** @param  Collection<int, Chapter>  $chapters */
    private function nearest(Photo $photo, Collection $chapters): ?int
    {
        if (! $photo->taken_at) {
            return null;
        }

        return $chapters->flatMap(fn (Chapter $c) => $c->photos->whereNotNull('taken_at')
            ->map(fn (Photo $p) => ['id' => $c->id, 'apart' => abs($p->taken_at->diffInMinutes($photo->taken_at))]))
            ->where('apart', '<=', self::NEAR)->sortBy('apart')->first()['id'] ?? null;
    }
}

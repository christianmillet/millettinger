<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Enums\Screening;
use App\Models\Chapter;
use App\Models\Event;
use App\Models\Person;
use App\Models\Photo;
use App\Models\PhotoBatch;
use App\Models\Rsvp;
use App\Services\PhotoEye\PhotoEye;
use App\Services\PhotoEye\PlainEye;
use App\Services\PhotoFilter\PhotoFilter;
use App\Services\PhotoStore;
use App\Support\PhotoSense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Sorting a pile of photos. They come in one at a time as drafts, are looked
 * over a few at a time, and then their uploader goes over the recommendation
 * and adds the ones they want. The browser asks for each step, so nothing
 * runs in the background and closing the page only pauses it.
 */
class PhotoBatchController extends Controller
{
    /** Photos in one look: enough to compare, few enough to answer quickly. */
    private const LOOK = 8;

    private const MOST = 500;

    public function store(Request $request, Event $event): JsonResponse|RedirectResponse
    {
        $album = $request->validate(['kind' => ['nullable', Rule::in(['upload', 'album'])]])['kind'] ?? 'upload';
        $this->authorize($album === 'album' ? 'update' : 'view', $event);

        $batch = PhotoBatch::create(['event_id' => $event->id, 'user_id' => $request->user()->id, 'kind' => $album]);
        if ($batch->isAlbum()) {
            $batch->pile()->update(['look' => null]);
        }

        return $request->wantsJson()
            ? response()->json(['id' => $batch->id, 'url' => route('batches.show', $batch)], 201)
            : redirect()->route('batches.show', $batch);
    }

    /** One photo or clip. "taken" is the file's own date, for when the camera left no stamp. */
    public function add(Request $request, PhotoBatch $batch, PhotoStore $store): JsonResponse
    {
        $this->mine($request, $batch);
        abort_if($batch->isAlbum() || $batch->status === BatchStatus::Published, 409);
        abort_if($batch->pile()->count() >= self::MOST, 422, 'That’s the most one batch can hold. Add these first, then bring the rest.');
        $validated = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp,heic,heif,mp4,mov,m4v,webm', 'max:204800'],
            'taken' => ['nullable', 'integer', 'min:0'],
        ], [
            'photo.uploaded' => 'This one is too big for the site to take.',
            'photo.mimes' => 'Only photos and video clips (MP4, MOV, WebM) can be added.',
            'photo.max' => 'Each file can be at most 200 MB.',
        ]);

        $file = $request->file('photo');
        $taken = PhotoSense::takenAt($file->getRealPath(), $file->getClientOriginalName())
            ?? (isset($validated['taken']) ? $this->fileDate((int) $validated['taken']) : null);
        $photo = $store->store($file, $request->user(), [
            'event_id' => $batch->event_id,
            'batch_id' => $batch->id,
            'taken_at' => $taken,
            'taken_on' => $taken?->toDateString(),
        ], draft: true);
        // HEIC only shows its time once it has been converted.
        if (! $photo->taken_at || $file->getClientOriginalExtension() !== pathinfo($photo->path, PATHINFO_EXTENSION)) {
            $this->clock($photo);
        }
        if ($batch->status === BatchStatus::Ready) {
            $batch->update(['status' => BatchStatus::Open]);
        }

        return response()->json(['id' => $photo->id], 201);
    }

    /** Puts near-identical shots together and says which photos to look at in each go. */
    public function sort(Request $request, PhotoBatch $batch): JsonResponse
    {
        $this->mine($request, $batch);
        set_time_limit(180);

        $photos = $this->inOrder($batch->pile()->where('kind', 'photo')->get())
            ->each(function (Photo $p) {
                if (! $p->fingerprint && $p->thumb_path) {
                    $p->fill(PhotoSense::measure((string) Storage::disk($p->disk)->get($p->thumb_path)) ?? []);
                }
                if (! $p->taken_at) {
                    $this->clock($p);
                }
                $p->save();
            });

        $looks = [];
        foreach (PhotoSense::bursts($this->inOrder($photos), maybe: true) as $burst) {
            if ($burst->every(fn (Photo $p) => $p->look !== null)) {
                continue;
            }
            $last = array_key_last($looks);
            if ($last !== null && count($looks[$last]) + $burst->count() <= self::LOOK) {
                array_push($looks[$last], ...$burst->pluck('id'));
            } else {
                $looks[] = $burst->pluck('id')->all();
            }
        }

        return response()->json(['looks' => $looks, 'total' => $photos->count()]);
    }

    public function look(Request $request, PhotoBatch $batch, PhotoEye $eye): JsonResponse
    {
        $this->mine($request, $batch);
        set_time_limit(240);
        ini_set('memory_limit', '1G');
        $ids = $request->validate(['photos' => ['required', 'array', 'max:12'], 'photos.*' => ['integer']])['photos'];
        $photos = $this->inOrder($batch->pile()->where('kind', 'photo')->whereIn('id', $ids)->get());
        if ($photos->every(fn (Photo $p) => $p->look !== null)) {
            return response()->json(['looked' => $photos->pluck('id')]);
        }

        $plain = (new PlainEye)->look($photos, $batch->event);
        $looks = $this->tryClaude($batch, $eye, fn () => $eye->look($photos, $batch->event)) ?? $plain;
        foreach ($photos as $p) {
            $look = $looks[$p->id] ?? $plain[$p->id];
            $p->update(['look' => $look, 'score' => $look['score']]);
        }

        return response()->json(['looked' => $photos->pluck('id')]);
    }

    /** With every photo looked at, sorts the keepers into moments and picks what leads each. */
    public function arrange(Request $request, PhotoBatch $batch, PhotoEye $eye): JsonResponse
    {
        $this->mine($request, $batch);
        set_time_limit(240);
        $event = $batch->event;
        $photos = $this->inOrder($batch->pile()->get());
        abort_if($photos->contains(fn (Photo $p) => $p->kind === 'photo' && $p->look === null), 409, 'Some photos haven’t been looked at yet.');

        $better = $this->bestTakes($photos);
        $kept = $photos->filter(fn (Photo $p) => $batch->isAlbum() || $p->kind === 'video' || ($p->look['keep'] && ! isset($better[$p->id])))->values();
        $chapters = $event->chapters()->with(['photos' => fn ($q) => $q->whereIn('screening', Screening::shown())])->get();
        $mayAdd = $batch->mayAddMoments();

        $worth = $kept->reject(fn (Photo $p) => isset($better[$p->id]) || $p->kind === 'photo' && ! $p->look['keep'])->values();
        $plan = $worth->isEmpty() ? ['moments' => [], 'highlights' => []]
            : ($this->tryClaude($batch, $eye, fn () => $eye->arrange($worth, $event, $chapters, $mayAdd))
                ?? (new PlainEye)->arrange($worth, $event, $chapters, $mayAdd));

        $moments = collect($plan['moments'])->map(fn (array $m, int $i) => [
            'key' => $m['chapter_id'] ? "c{$m['chapter_id']}" : "n{$i}", 'title' => $m['title'], 'chapter_id' => $m['chapter_id'],
        ]);
        $placed = [];
        foreach ($plan['moments'] as $i => $m) {
            $placed += array_fill_keys($m['photos'], $moments[$i]['key']);
        }

        DB::transaction(function () use ($batch, $photos, $kept, $better, $plan, $moments, $placed) {
            $in = $kept->pluck('id')->flip();
            foreach ($photos as $p) {
                // Photos already in a moment stay there; the host put them in it.
                $moment = $p->chapter_id ? "c{$p->chapter_id}" : ($placed[$p->id] ?? $placed[$better[$p->id] ?? 0] ?? null);
                $p->update(['look' => [...($p->look ?? []),
                    'better' => $better[$p->id] ?? null,
                    'pick' => in_array($p->id, $plan['highlights'], true) ? 'highlight' : ($in->has($p->id) ? 'album' : 'out'),
                    'moment' => $moment,
                ]]);
            }
            $batch->update(['moments' => $moments->all(), 'status' => BatchStatus::Ready]);
        });

        return response()->json(['ready' => true]);
    }

    public function show(Request $request, PhotoBatch $batch, PhotoEye $eye): Response|RedirectResponse
    {
        $this->mine($request, $batch);
        $event = $batch->event;
        $photos = $this->inOrder($batch->pile()->with('people:id')->get());
        if ($photos->isEmpty() && $batch->status !== BatchStatus::Open) {
            return redirect()->route('events.album', $event);
        }

        $chapters = $event->chapters()->get();
        $suggested = collect($batch->moments ?? [])->whereNull('chapter_id');
        $key = collect();
        $add = function (?Person $p, string $role) use ($key) {
            if ($p && ! $key->contains('id', $p->id)) {
                $key->push(['id' => $p->id, 'name' => $p->label(), 'avatar' => $p->avatarUrl(), 'role' => $role]);
            }
        };
        $event->honorees->each(fn (Person $p) => $add($p, 'honoree'));
        $add($event->host?->person, 'host');
        if (! $batch->isAlbum()) {
            $add($batch->user->person, 'uploader');
        }

        return Inertia::render('Events/Curate', [
            'batch' => ['id' => $batch->id, 'kind' => $batch->kind, 'status' => $batch->status->value, 'by_hand' => $batch->by_hand, 'claude' => $eye->sees()],
            'event' => ['id' => $event->id, 'title' => $event->title],
            'photos' => $photos->map(fn (Photo $p) => [
                'id' => $p->id,
                'kind' => $p->kind,
                'src' => route('photos.file', $p),
                'thumb' => $p->thumb_path ? route('photos.file', [$p, 'thumb']) : null,
                'w' => $p->width,
                'h' => $p->height,
                'people' => $p->people->pluck('id'),
                'looked' => $p->kind === 'video' || $p->look !== null,
                'score' => $p->score,
                'issues' => $p->look['issues'] ?? [],
                'about' => $p->look['about'] ?? null,
                'better' => $p->look['better'] ?? null,
                'pick' => $p->look['pick'] ?? 'album',
                'moment' => $p->look['moment'] ?? ($p->chapter_id ? "c{$p->chapter_id}" : null),
            ]),
            'moments' => $chapters->map(fn (Chapter $c) => ['key' => "c{$c->id}", 'title' => $c->title, 'chapter_id' => $c->id])->concat($suggested)->values(),
            'mayAdd' => $batch->mayAddMoments(),
            'key_people' => $key,
            'people' => Rsvp::query()->with('person')->where('event_id', $event->id)->get()->pluck('person')
                ->concat($event->honorees)->push($event->host?->person)->filter()->unique('id')
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label()])->sortBy('name')->values(),
        ]);
    }

    /** The uploader has decided. What they leave out stays a draft only they can see. */
    public function publish(Request $request, PhotoBatch $batch, PhotoFilter $filter): RedirectResponse
    {
        $this->mine($request, $batch);
        $validated = $request->validate([
            'photos' => ['required', 'array'],
            'photos.*.id' => ['required', 'integer', 'distinct'],
            'photos.*.pick' => ['required', Rule::in(['highlight', 'album', 'out'])],
            'photos.*.moment' => ['nullable', 'string', 'max:20'],
            'moments' => ['array'],
            'moments.*.key' => ['required', 'string', 'max:20'],
            'moments.*.title' => ['required', 'string', 'max:120'],
            'moments.*.chapter_id' => ['nullable', 'integer'],
        ], ['moments.*.title.required' => 'Give every moment a name.']);

        $user = $request->user();
        $event = $batch->event;
        [$added, $held] = DB::transaction(function () use ($batch, $validated, $user, $filter) {
            PhotoBatch::query()->whereKey($batch->id)->lockForUpdate()->first();
            $wanted = collect($validated['photos'])->keyBy('id');
            $photos = $batch->pile()->whereIn('id', $wanted->keys())->get();
            $in = $batch->isAlbum() ? $photos : $photos->filter(fn (Photo $p) => $wanted[$p->id]['pick'] !== 'out');
            $chapterIds = $this->chapters($batch, $validated['moments'] ?? [], $in->map(fn (Photo $p) => $wanted[$p->id]['moment'] ?? null)->filter()->unique());
            $held = 0;

            foreach ($in as $p) {
                $choice = $wanted[$p->id];
                $changes = ['highlight' => $choice['pick'] === 'highlight', 'chapter_id' => $p->chapter_id ?? $chapterIds[$choice['moment'] ?? ''] ?? null];
                if (! $batch->isAlbum()) {
                    $changes += $this->screened($p, $user->canHost() && ! $filter->automatic(), $user->id);
                    $held += $changes['screening'] === Screening::Held ? 1 : 0;
                }
                $p->update($changes);
            }
            // What was left out can be added later, so it follows the moments that now exist.
            $batch->pile()->get()->filter(fn (Photo $p) => str_starts_with($p->look['moment'] ?? '', 'n') && isset($chapterIds[$p->look['moment']]))
                ->each(fn (Photo $p) => $batch->isAlbum() ?: $p->update(['look' => [...$p->look, 'moment' => "c{$chapterIds[$p->look['moment']]}"]]));
            $batch->update([
                'status' => BatchStatus::Published,
                'moments' => collect($batch->moments ?? [])->reject(fn (array $m) => isset($chapterIds[$m['key']]))->values()->all(),
            ]);

            return [$in->count(), $held];
        });

        $line = $batch->isAlbum() ? 'The album opens on its highlights now.' : ($added === 1 ? 'One photo added.' : "{$added} photos added.");
        if ($held) {
            $line .= $held === 1 ? ' One is being held for a host to check before anyone sees it.' : " {$held} are being held for a host to check before anyone sees them.";
        }

        return redirect()->route('events.album', $event)->with('status', $line);
    }

    /** Throws away what is still waiting. Photos already in the album are not touched. */
    public function destroy(Request $request, PhotoBatch $batch, PhotoStore $store): RedirectResponse
    {
        $this->mine($request, $batch);
        if (! $batch->isAlbum()) {
            $batch->pile()->get()->each(fn (Photo $p) => $store->delete($p));
        }
        $batch->delete();

        return redirect()->route('events.album', $batch->event_id)->with('status', $batch->isAlbum() ? 'Nothing was changed.' : 'The ones you left out are gone.');
    }

    /** Only whoever started a batch sees it, and only while they can still see the event (or, for the album, run it). */
    private function mine(Request $request, PhotoBatch $batch): void
    {
        abort_unless($batch->user_id === $request->user()->id, 403);
        $this->authorize($batch->isAlbum() ? 'update' : 'view', $batch->event);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $ask
     * @return T|null Null when Claude isn't connected or couldn't answer, which is noted so the page can say so.
     */
    private function tryClaude(PhotoBatch $batch, PhotoEye $eye, callable $ask): mixed
    {
        if ($eye->sees()) {
            try {
                return $ask();
            } catch (Throwable $e) {
                Log::warning('Claude could not look over photos', ['batch' => $batch->id, 'error' => $e->getMessage()]);
            }
        }
        PhotoBatch::query()->whereKey($batch->id)->update(['by_hand' => true]);

        return null;
    }

    /**
     * Follows "the better one is…" to the end, so every repeat points at one
     * best take, and nothing points in a circle.
     *
     * @param  Collection<int, Photo>  $photos
     * @return array<int, int>
     */
    private function bestTakes(Collection $photos): array
    {
        $next = $photos->mapWithKeys(fn (Photo $p) => [$p->id => $p->look['better'] ?? null])->all();
        $best = [];
        foreach (array_keys($next) as $id) {
            $path = [];
            $end = $id;
            while (isset($next[$end]) && ! in_array($end, $path, true)) {
                $path[] = $end;
                $end = $next[$end];
            }
            // In a circle, the first of them stays.
            if (in_array($end, $path, true)) {
                $end = min(array_slice($path, (int) array_search($end, $path, true)));
            }
            if ($end !== $id && array_key_exists($end, $next)) {
                $best[$id] = $end;
            }
        }

        return $best;
    }

    /**
     * The chapter behind each moment that has photos, making the new ones.
     *
     * @param  list<array{key: string, title: string, chapter_id?: ?int}>  $moments
     * @param  Collection<int, string>  $used
     * @return array<string, int>
     */
    private function chapters(PhotoBatch $batch, array $moments, Collection $used): array
    {
        $event = $batch->event;
        $mayAdd = $batch->mayAddMoments();
        $ids = $event->chapters()->pluck('id')->mapWithKeys(fn (int $id) => ["c{$id}" => $id])->all();
        $position = (int) $event->chapters()->max('position');
        foreach ($moments as $m) {
            if (isset($ids[$m['key']]) || ! $mayAdd || ! $used->contains($m['key'])) {
                continue;
            }
            $ids[$m['key']] = $event->chapters()->create(['title' => $m['title'], 'position' => ++$position])->id;
        }

        return $ids;
    }

    /**
     * What the image filter said on upload takes effect now. With no
     * automatic filter a host is the check, and a host adding their own
     * photos has just gone over every one.
     *
     * @return array<string, mixed>
     */
    private function screened(Photo $photo, bool $checkedByHost, int $userId): array
    {
        return match (true) {
            $photo->screening_note === null => ['screening' => Screening::Clear],
            $checkedByHost => ['screening' => Screening::Released, 'reviewed_by' => $userId, 'reviewed_at' => now()],
            default => ['screening' => Screening::Held],
        };
    }

    /**
     * @param  Collection<int, Photo>  $photos
     * @return Collection<int, Photo>
     */
    private function inOrder(Collection $photos): Collection
    {
        return $photos->sortBy(fn (Photo $p) => AlbumController::takenOrder($p))->values();
    }

    private function clock(Photo $photo): void
    {
        $taken = PhotoSense::takenAt(Storage::disk($photo->disk)->path($photo->path));
        if ($taken) {
            $photo->update(['taken_at' => $taken, 'taken_on' => $taken->toDateString()]);
        }
    }

    /** A file dated just now was only saved just now (a phone exporting it), which says nothing about when it was taken. */
    private function fileDate(int $milliseconds): ?Carbon
    {
        $date = Carbon::createFromTimestampMs($milliseconds, config('app.timezone'));

        return $date->gt(now()->subMinutes(10)) ? null : $date;
    }
}

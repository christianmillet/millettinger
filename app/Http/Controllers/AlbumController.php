<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Enums\RsvpStatus;
use App\Enums\Screening;
use App\Models\Chapter;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Photo;
use App\Models\PhotoBatch;
use App\Models\Rsvp;
use App\Support\Highlights;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The event album: the part of the event page people come back to. It opens
 * on a cover, tells the day in chapters, and is made for reacting together
 * (hearts everyone can see, comments on photos and on chapters), not for
 * collecting files. A slideshow plays it on the living-room TV.
 */
class AlbumController extends Controller
{
    /** How many photos the "Most loved" row holds, and how many hearted ones it needs before it shows. */
    private const LOVED = 8;

    private const LOVED_MIN = 3;

    public function show(Request $request, Event $event): Response
    {
        $this->authorize('view', $event);
        $user = $request->user();
        $canManage = $user->can('update', $event);

        $photos = Photo::query()->visibleTo($user)->where('event_id', $event->id)
            ->with(['people:id', 'uploader:id,person_id', 'event'])
            ->withCount(['hearts', 'comments'])
            ->withExists(['hearts as hearted' => fn (Builder $q) => $q->where('users.id', $user->id)])
            ->get()
            ->sortBy(fn (Photo $p) => self::takenOrder($p))
            ->values();

        $chapters = $event->chapters()->with(['comments.user.person'])->get();
        $going = Rsvp::query()->with('person')->where('event_id', $event->id)->where('status', RsvpStatus::Yes->value)->get()
            ->sortBy(fn (Rsvp $r) => $r->person->label())->values();
        $shown = $photos->reject(fn (Photo $p) => $p->isHidden());
        // What each moment leads with; the rest is a tap away.
        $reels = $shown->groupBy(fn (Photo $p) => $p->chapter_id ?? 0)->flatMap(fn (Collection $mine) => Highlights::pick($mine, $event))->flip();
        $waiting = PhotoBatch::query()->where('event_id', $event->id)->where('user_id', $user->id)->where('kind', 'upload')->latest('id')->get()
            ->map(fn (PhotoBatch $b) => ['id' => $b->id, 'count' => $b->pile()->count(), 'done' => $b->status === BatchStatus::Published])
            ->where('count', '>', 0)->values();

        return Inertia::render('Events/Album', [
            'event' => [
                ...$event->card(),
                'cover_url' => $event->coverUrl(still: false),
                'cover_still' => $event->coverUrl(),
                'cover_kind' => $event->coverPick()?->kind === 'video' ? 'video' : 'image',
                'cover_photo_id' => $event->coverPick()?->id,
                'address' => $event->address,
                'phase' => $event->phase(),
            ],
            'photos' => $photos->map(fn (Photo $p) => [...$p->card(), 'hearted' => (bool) $p->hearted, 'lead' => $reels->has($p->id)]),
            'chapters' => $chapters->map(fn (Chapter $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'story' => $c->story,
                'comments' => Comment::thread($c->comments, $user),
            ]),
            'loved' => $this->loved($shown),
            'life' => [
                'faces' => $going->take(14)->map(fn (Rsvp $r) => ['id' => $r->person_id, 'name' => $r->person->label(), 'avatar' => $r->person->avatarUrl()]),
                'going' => $going->count(),
                'photos' => $shown->count(),
                'hearts' => (int) $shown->sum('hearts_count'),
                'comments' => (int) $shown->sum('comments_count') + $chapters->sum(fn (Chapter $c) => $c->comments->count()),
            ],
            'tagPeople' => Rsvp::query()->with('person')->where('event_id', $event->id)->get()
                ->map(fn (Rsvp $r) => ['id' => $r->person_id, 'name' => $r->person->label()])->sortBy('name')->values(),
            'canManage' => $canManage,
            'waiting' => $waiting,
            'open' => $request->integer('photo') ?: null,
        ]);
    }

    /**
     * The slideshow: the whole album, one chapter, or the most loved, each
     * chapter opening on a title card. Hidden photos never play, not even
     * for the few who can still see them in the album.
     */
    public function slideshow(Request $request, Event $event): Response
    {
        $this->authorize('view', $event);
        $chapterId = $request->integer('chapter') ?: null;
        $lovedOnly = $request->boolean('loved');
        $leadsOnly = $request->boolean('highlights');

        $photos = Photo::query()->visibleTo($request->user())->where('event_id', $event->id)->whereNull('hidden_at')
            ->when($chapterId, fn (Builder $q) => $q->where('chapter_id', $chapterId))
            ->with(['people:id', 'uploader:id,person_id'])
            ->withCount('hearts')
            ->get()
            ->sortBy(fn (Photo $p) => self::takenOrder($p))
            ->values();
        if ($leadsOnly) {
            $leads = $photos->groupBy(fn (Photo $p) => $p->chapter_id ?? 0)->flatMap(fn (Collection $mine) => Highlights::pick($mine, $event));
            $photos = $photos->whereIn('id', $leads)->values();
        }
        $chapters = $event->chapters()->get();
        $slide = fn (Photo $p) => ['type' => $p->kind, 'id' => $p->id, 'src' => route('photos.file', $p), 'caption' => $p->caption];

        if ($lovedOnly) {
            $slides = collect([['type' => 'title', 'title' => 'Most loved', 'story' => $event->title]])
                ->concat($photos->where('hearts_count', '>', 0)->sortByDesc('hearts_count')->take(30)->values()->map($slide));
        } else {
            // Chapters in their order, each behind its title card; the unsorted run last (or alone, with no chapters).
            $slides = $chapters->filter(fn (Chapter $c) => ! $chapterId || $c->id === $chapterId)
                ->flatMap(function (Chapter $c) use ($photos, $slide) {
                    $mine = $photos->where('chapter_id', $c->id)->values();

                    return $mine->isEmpty() ? [] : [['type' => 'title', 'title' => $c->title, 'story' => $c->story], ...$mine->map($slide)];
                })
                ->concat($chapterId ? [] : $photos->whereNull('chapter_id')->values()->map($slide))
                ->values();
            $slides->prepend(['type' => 'title', 'title' => $event->title, 'story' => $event->starts_at->format('F j, Y').($event->location ? ' · '.$event->location : '')]);
        }

        return Inertia::render('Events/Slideshow', [
            'event' => ['id' => $event->id, 'title' => $event->title],
            'slides' => $slides->values(),
            'chapter' => $chapterId,
            'loved' => $lovedOnly,
        ]);
    }

    /** The host picks the cover from the album, or goes back to the invitation graphic. */
    public function cover(Request $request, Event $event): RedirectResponse
    {
        $this->authorize('update', $event);
        $validated = $request->validate(['photo_id' => ['nullable', 'integer']]);
        $photo = isset($validated['photo_id'])
            ? Photo::query()->where('event_id', $event->id)->whereIn('screening', Screening::shown())->whereNull('hidden_at')->findOrFail($validated['photo_id'])
            : null;

        $event->update(['cover_photo_id' => $photo?->id]);

        return back()->with('status', $photo ? 'That’s the album’s cover now.' : 'The invitation graphic is the cover again.');
    }

    public function storeChapter(Request $request, Event $event): RedirectResponse
    {
        $this->authorize('update', $event);
        $validated = $this->validateChapter($request);

        $event->chapters()->create([...$validated, 'position' => (int) $event->chapters()->max('position') + 1]);

        return back()->with('status', 'Chapter added.');
    }

    public function updateChapter(Request $request, Event $event, Chapter $chapter): RedirectResponse
    {
        $this->authorize('update', $event);
        abort_unless($chapter->event_id === $event->id, 404);

        $chapter->update($this->validateChapter($request));

        return back()->with('status', 'Chapter saved.');
    }

    /** Moves a chapter one place earlier or later. */
    public function moveChapter(Request $request, Event $event, Chapter $chapter): RedirectResponse
    {
        $this->authorize('update', $event);
        abort_unless($chapter->event_id === $event->id, 404);
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $order = $event->chapters()->get()->values();
        $at = $order->search(fn (Chapter $c) => $c->id === $chapter->id);
        $swap = $direction === 'up' ? $at - 1 : $at + 1;
        if ($swap >= 0 && $swap < $order->count()) {
            $order = $order->all();
            [$order[$at], $order[$swap]] = [$order[$swap], $order[$at]];
            DB::transaction(fn () => collect($order)->each(fn (Chapter $c, int $i) => $c->update(['position' => $i + 1])));
        }

        return back();
    }

    /** Its photos stay in the album, unsorted. */
    public function destroyChapter(Event $event, Chapter $chapter): RedirectResponse
    {
        $this->authorize('update', $event);
        abort_unless($chapter->event_id === $event->id, 404);
        $chapter->delete();

        return back()->with('status', 'Chapter removed. Its photos are still in the album.');
    }

    /**
     * @return array{title: string, story: ?string}
     */
    private function validateChapter(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'story' => ['nullable', 'string', 'max:1000'],
        ], ['title.required' => 'Give the chapter a name.']);
    }

    /** In the order taken, as far as we know it: the camera's own clock, or the day taken (or added), then when added. */
    public static function takenOrder(Photo $p): string
    {
        if ($p->taken_at) {
            return $p->taken_at->format('Y-m-dHis').str_pad((string) $p->id, 10, '0', STR_PAD_LEFT);
        }

        return ($p->taken_on?->toDateString() ?? $p->created_at->toDateString()).$p->created_at->format('His').str_pad((string) $p->id, 10, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection<int, Photo>  $photos
     * @return list<int>
     */
    private function loved(Collection $photos): array
    {
        $hearted = $photos->where('hearts_count', '>', 0);
        if ($hearted->count() < self::LOVED_MIN) {
            return [];
        }

        return $hearted->sortByDesc(fn (Photo $p) => $p->hearts_count * 10000 + $p->comments_count)->take(self::LOVED)->pluck('id')->values()->all();
    }
}

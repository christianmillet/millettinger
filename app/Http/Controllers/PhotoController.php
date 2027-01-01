<?php

namespace App\Http\Controllers;

use App\Enums\Audience;
use App\Enums\MomentKind;
use App\Models\Chapter;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Moment;
use App\Models\Person;
use App\Models\Photo;
use App\Models\User;
use App\Services\PhotoStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Photos section: an album per event, plus family photos that belong to
 * no event. Modeled on TrojanConnect's photos page (upload, mosaic/grid,
 * lightbox, tagging), organized by event instead of by class year.
 */
class PhotoController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $album = $request->integer('album') ?: null;
        $event = $album ? Event::findOrFail($album) : null;

        if ($event) {
            $this->authorize('view', $event);
        }

        $photos = Photo::query()->visibleTo($user)->with('event')
            ->when($event, fn ($q) => $q->where('event_id', $event->id))
            ->when($request->string('show')->toString() === 'family', fn ($q) => $q->whereNull('event_id'))
            ->latest()
            ->paginate(60)
            ->withQueryString();

        $albums = Event::query()->visibleTo($user)
            ->whereHas('photos')
            ->withCount('photos')
            ->with(['photos' => fn ($q) => $q->latest()->limit(4)])
            ->orderByDesc('starts_at')
            ->get()
            ->map(fn (Event $e) => [
                'id' => $e->id,
                'title' => $e->title,
                'date' => $e->starts_at->toIso8601String(),
                'count' => $e->photos_count,
                'covers' => $e->photos->map(fn (Photo $p) => route('photos.file', [$p, 'thumb']))->values(),
            ]);

        return Inertia::render('Photos/Index', [
            'photos' => [
                'data' => collect($photos->items())->map(fn (Photo $p) => $p->card()),
                'next' => $photos->nextPageUrl(),
                'total' => $photos->total(),
            ],
            'albums' => $albums,
            'album' => $event ? ['id' => $event->id, 'title' => $event->title, 'date' => $event->starts_at->toIso8601String()] : null,
            'filter' => $request->string('show')->toString() ?: null,
            'uploadTo' => Event::query()->visibleTo($user)->where('starts_at', '<=', now()->addDay())
                ->orderByDesc('starts_at')->limit(30)->get(['id', 'title', 'starts_at'])
                ->map(fn (Event $e) => ['id' => $e->id, 'title' => $e->title]),
            'people' => Person::query()->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label()]),
        ]);
    }

    public function show(Request $request, Photo $photo): Response|RedirectResponse
    {
        $this->authorize('view', $photo);
        // An album photo's own link is the album, opened on that photo.
        if ($photo->event_id) {
            return redirect()->route('events.album', [$photo->event_id, 'photo' => $photo->id]);
        }
        $photo->load(['event', 'people', 'comments.user.person', 'uploader.person']);

        return Inertia::render('Photos/Show', [
            'photo' => [
                ...$photo->card(),
                'uploaded_by' => $photo->uploader?->label(),
                'people' => $photo->people->map(fn ($p) => ['id' => $p->id, 'name' => $p->label()]),
                'can_edit' => $request->user()->can('update', $photo),
            ],
            'comments' => $photo->comments->sortBy('created_at')->values()->map(fn ($c) => $c->card($request->user())),
            'everyone' => Person::query()->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->label()]),
            // The photos either side in the same album (or the family photos), newest first.
            'newer' => $this->neighbour($request, $photo, '>'),
            'older' => $this->neighbour($request, $photo, '<'),
        ]);
    }

    public function store(Request $request, PhotoStore $store): RedirectResponse
    {
        $validated = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:30'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,heic,heif,mp4,mov,m4v,webm', 'max:204800'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'chapter_id' => ['nullable', 'integer'],
            'caption' => ['nullable', 'string', 'max:500'],
            'people' => ['array'],
            'people.*' => ['integer', 'exists:people,id'],
        ], [
            'photos.required' => 'Choose at least one photo.',
            'photos.*.mimes' => 'Only photos and video clips (MP4, MOV, WebM) can be added.',
            'photos.*.max' => 'Each file can be at most 200 MB.',
        ]);

        if ($validated['event_id'] ?? null) {
            $this->authorize('view', Event::findOrFail($validated['event_id']));
        }
        // Whoever adds photos picks a chapter, or leaves them unsorted.
        $chapterId = ($validated['chapter_id'] ?? null) && ($validated['event_id'] ?? null)
            ? Chapter::query()->where('event_id', $validated['event_id'])->findOrFail($validated['chapter_id'])->id
            : null;

        // A photo with no event is the smallest moment: it takes the default
        // audience (the people in it and their households), never "everyone".
        $moment = null;
        if (! ($validated['event_id'] ?? null)) {
            $moment = Moment::create([
                'title' => str($validated['caption'] ?? '')->limit(120)->toString() ?: 'Photos from '.now()->format('F j'),
                'kind' => MomentKind::Everyday,
                'happened_on' => now()->toDateString(),
                'audience' => Audience::People,
                'posted_by' => $request->user()->id,
            ]);
            $moment->people()->syncWithPivotValues($validated['people'] ?? [], ['role' => 'about']);
        }

        $held = 0;
        foreach ($request->file('photos') as $file) {
            $photo = $store->store($file, $request->user(), [
                'event_id' => $validated['event_id'] ?? null,
                'moment_id' => $moment?->id,
                'chapter_id' => $chapterId,
                'caption' => $validated['caption'] ?? null,
            ]);
            $photo->people()->syncWithPivotValues($validated['people'] ?? [], ['tagged_by' => $request->user()->id]);
            $held += $photo->isShown() ? 0 : 1;
        }

        $count = count($request->file('photos'));
        $line = $count === 1 ? 'Photo added.' : "{$count} photos added.";
        if ($held) {
            $line .= $held === 1 ? ' One is being held for a host to check before anyone sees it.' : " {$held} are being held for a host to check before anyone sees them.";
        }

        return back()->with('status', $line);
    }

    public function update(Request $request, Photo $photo): RedirectResponse|JsonResponse
    {
        $this->authorize('view', $photo);

        $validated = $request->validate([
            'caption' => ['nullable', 'string', 'max:500'],
            'people' => ['array'],
            'people.*' => ['integer', 'exists:people,id'],
            'chapter_id' => ['nullable', 'integer'],
        ]);

        // The host, or whoever added it, moves it between chapters.
        if (array_key_exists('chapter_id', $validated)) {
            $this->authorize('move', $photo);
            $photo->update(['chapter_id' => $validated['chapter_id']
                ? Chapter::query()->where('event_id', $photo->event_id)->findOrFail($validated['chapter_id'])->id
                : null]);
        }

        // Anyone who can see a photo may tag the people in it; only its owner may re-caption it.
        if (array_key_exists('caption', $validated) && $request->user()->can('update', $photo)) {
            $photo->update(['caption' => $validated['caption']]);
        }
        if (array_key_exists('people', $validated)) {
            $photo->people()->syncWithPivotValues($validated['people'], ['tagged_by' => $request->user()->id]);
        }

        return $request->wantsJson() ? response()->json(['saved' => true]) : back()->with('status', 'Photo saved.');
    }

    public function destroy(Photo $photo, PhotoStore $store): RedirectResponse
    {
        $this->authorize('delete', $photo);
        $eventId = $photo->event_id;
        $store->delete($photo);

        return $eventId
            ? redirect()->route('events.album', $eventId)->with('status', 'Photo removed.')
            : redirect()->route('photos')->with('status', 'Photo removed.');
    }

    /**
     * What the album's viewer shows beside a photo: who is in it, who took
     * it, its chapter, who loved it, the conversation, and what this viewer
     * may do with it.
     */
    public function details(Request $request, Photo $photo): JsonResponse
    {
        $this->authorize('view', $photo);
        $user = $request->user();
        $photo->load(['people', 'uploader.person', 'chapter', 'event', 'comments.user.person']);

        return response()->json([
            'id' => $photo->id,
            'caption' => $photo->caption,
            'at' => ($photo->taken_on ?? $photo->created_at)->toIso8601String(),
            'uploader' => $photo->uploader ? ['name' => $photo->uploader->label(), 'person_id' => $photo->uploader->person_id] : null,
            'chapter' => $photo->chapter ? ['id' => $photo->chapter->id, 'title' => $photo->chapter->title] : null,
            'people' => $photo->people->sortBy(fn ($p) => $p->label())->values()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->label(), 'avatar' => $p->avatarUrl()]),
            ...$this->heartsFor($photo, $user),
            'comments' => Comment::thread($photo->comments, $user),
            'hidden' => $photo->isHidden(),
            'hidden_by_me' => $photo->isHidden() && $photo->hidden_by === $user->id,
            'can' => [
                'hide' => $user->can('hide', $photo),
                'unhide' => $user->can('unhide', $photo),
                'move' => $photo->event_id !== null && $user->can('move', $photo),
                'cover' => $photo->event !== null && ! $photo->isHidden() && $user->can('update', $photo->event),
                'delete' => $user->can('delete', $photo),
            ],
        ]);
    }

    /** A heart is a public reaction: one tap adds yours, another takes it back. */
    public function heart(Request $request, Photo $photo): JsonResponse
    {
        $this->authorize('view', $photo);
        $photo->hearts()->toggle([$request->user()->id => ['created_at' => now()]]);

        return response()->json($this->heartsFor($photo, $request->user()));
    }

    /**
     * Someone in the photo takes it out of the album: the grid, the
     * slideshow, other people's pages. The uploader, the hosts and the one
     * who hid it still see it, marked. No one is named.
     */
    public function hide(Request $request, Photo $photo): RedirectResponse|JsonResponse
    {
        $this->authorize('hide', $photo);
        $photo->update(['hidden_at' => now(), 'hidden_by' => $request->user()->id]);
        if ($photo->event && $photo->event->cover_photo_id === $photo->id) {
            $photo->event->update(['cover_photo_id' => null]);
        }

        return $request->wantsJson()
            ? response()->json(['hidden' => true])
            : back()->with('status', 'Hidden. Only you, whoever added it and the hosts can see it now.');
    }

    /** Only the person who hid it can show it again. */
    public function unhide(Request $request, Photo $photo): RedirectResponse|JsonResponse
    {
        $this->authorize('unhide', $photo);
        $photo->update(['hidden_at' => null, 'hidden_by' => null]);

        return $request->wantsJson() ? response()->json(['hidden' => false]) : back()->with('status', 'It’s back in the album.');
    }

    public function file(Request $request, Photo $photo, ?string $variant = null): StreamedResponse|BinaryFileResponse
    {
        $this->authorize('view', $photo);
        $path = $variant === 'thumb' && $photo->thumb_path ? $photo->thumb_path : $photo->path;
        abort_unless(Storage::disk($photo->disk)->exists($path), 404);

        // One photo at a time, saved under a name that says where it's from.
        if ($request->boolean('download') && $variant !== 'thumb') {
            $name = str($photo->event?->title ?? 'Photo')->slug()->append('-'.$photo->id.'.'.pathinfo($photo->path, PATHINFO_EXTENSION))->toString();

            return Storage::disk($photo->disk)->download($path, $name);
        }

        // Videos are streamed with range support so the player can seek.
        if ($photo->kind === 'video' && $variant !== 'thumb') {
            return response()->file(Storage::disk($photo->disk)->path($path), ['Content-Type' => $photo->mime, 'Cache-Control' => 'private, max-age=86400']);
        }

        return Storage::disk($photo->disk)->response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * @return array{hearts: array{count: int, mine: bool, faces: mixed}}
     */
    private function heartsFor(Photo $photo, User $user): array
    {
        $hearts = $photo->hearts()->with('person')->orderByPivot('created_at', 'desc')->get();

        return ['hearts' => [
            'count' => $hearts->count(),
            'mine' => $hearts->contains('id', $user->id),
            'faces' => $hearts->take(8)->map(fn (User $u) => [
                'name' => $u->label(),
                'avatar' => $u->person?->avatarUrl(),
                'person_id' => $u->person_id,
            ])->values(),
        ]];
    }

    private function neighbour(Request $request, Photo $photo, string $op): ?int
    {
        return Photo::query()->visibleTo($request->user())
            ->when($photo->event_id, fn ($q) => $q->where('event_id', $photo->event_id), fn ($q) => $q->whereNull('event_id'))
            ->where('id', $op, $photo->id)
            ->orderBy('id', $op === '>' ? 'asc' : 'desc')
            ->value('id');
    }
}

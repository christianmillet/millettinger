<?php

namespace App\Http\Controllers;

use App\Enums\Screening;
use App\Models\Photo;
use App\Services\PhotoStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the image filter held back. A host looks, and either releases a photo
 * the filter got wrong (a baby in the bath, a day at the beach) or removes it.
 */
class ReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('review', Photo::class);

        $held = Photo::query()->with(['uploader.person', 'event', 'moment'])
            ->where('screening', Screening::Held->value)->oldest()->limit(100)->get();

        return Inertia::render('Memories/Review', [
            'photos' => $held->map(fn (Photo $p) => [
                ...$p->card(),
                'uploaded_by' => $p->uploader?->label(),
                'note' => $p->screening_note,
                'moment' => $p->moment ? ['id' => $p->moment->id, 'title' => $p->moment->title] : null,
            ]),
        ]);
    }

    public function release(Request $request, Photo $photo): RedirectResponse
    {
        $this->authorize('review', Photo::class);
        abort_unless($photo->screening === Screening::Held, 404);
        $photo->update(['screening' => Screening::Released, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return back()->with('status', 'Released. Everyone who can see it will now.');
    }

    public function remove(Photo $photo, PhotoStore $store): RedirectResponse
    {
        $this->authorize('review', Photo::class);
        abort_unless($photo->screening === Screening::Held, 404);
        $store->delete($photo);

        return back()->with('status', 'Removed for good.');
    }
}

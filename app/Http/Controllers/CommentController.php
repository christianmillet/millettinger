<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Moment;
use App\Models\Photo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Comments on an event, a chapter of its album, a moment or a photo, for
 * anyone who can see it. Replies go one level deep. The album's viewer talks
 * to this as JSON so the photo stays on screen.
 */
class CommentController extends Controller
{
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'on' => ['required', Rule::in(['event', 'photo', 'moment', 'chapter'])],
            'id' => ['required', 'integer'],
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
        ], ['body.required' => 'Write something first.']);

        $subject = match ($validated['on']) {
            'event' => Event::findOrFail($validated['id']),
            'moment' => Moment::findOrFail($validated['id']),
            'chapter' => Chapter::findOrFail($validated['id']),
            default => Photo::findOrFail($validated['id']),
        };
        $this->authorize('view', $subject instanceof Chapter ? $subject->event : $subject);

        // A reply to a reply joins the same thread: one level deep.
        $parent = isset($validated['parent_id']) ? $subject->comments()->find($validated['parent_id']) : null;
        abort_if(isset($validated['parent_id']) && ! $parent, 422);

        $comment = $subject->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $parent ? ($parent->parent_id ?? $parent->id) : null,
            'body' => $validated['body'],
        ]);

        if ($request->wantsJson()) {
            return response()->json(['comments' => Comment::thread($subject->comments()->get(), $request->user())], 201);
        }

        return back()->with('status', 'Comment posted.');
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->id === $comment->user_id || $request->user()->isAdmin(), 403);
        $subject = $comment->commentable;
        $comment->delete();

        if ($request->wantsJson()) {
            return response()->json(['comments' => $subject ? Comment::thread($subject->comments()->get(), $request->user()) : []]);
        }

        return back();
    }
}

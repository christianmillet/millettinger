<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Comments on an event or a photo, for anyone who can see it. */
class CommentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'on' => ['required', Rule::in(['event', 'photo'])],
            'id' => ['required', 'integer'],
            'body' => ['required', 'string', 'max:2000'],
        ], ['body.required' => 'Write something first.']);

        $subject = $validated['on'] === 'event' ? Event::findOrFail($validated['id']) : Photo::findOrFail($validated['id']);
        $this->authorize('view', $subject);

        $subject->comments()->create(['user_id' => $request->user()->id, 'body' => $validated['body']]);

        return back()->with('status', 'Comment posted.');
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        abort_unless($request->user()->id === $comment->user_id || $request->user()->isAdmin(), 403);
        $comment->delete();

        return back();
    }
}

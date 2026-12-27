<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['commentable_type', 'commentable_id', 'user_id', 'parent_id', 'body'])]
class Comment extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, mixed>
     */
    public function card(?User $viewer): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->user->label(),
            'author_person_id' => $this->user->person_id,
            'author_avatar' => $this->user->person?->avatarUrl(),
            'parent_id' => $this->parent_id,
            'at' => $this->created_at->toIso8601String(),
            'can_delete' => $viewer && ($viewer->id === $this->user_id || $viewer->isAdmin()),
        ];
    }

    /**
     * A conversation newest last, with replies one level deep under the
     * comment they answer.
     *
     * @param  Collection<int, Comment>  $comments
     * @return list<array<string, mixed>>
     */
    public static function thread(Collection $comments, ?User $viewer): array
    {
        $comments->loadMissing('user.person');
        $sorted = $comments->sortBy(fn (Comment $c) => [$c->created_at, $c->id]);
        $replies = $sorted->whereNotNull('parent_id')->groupBy('parent_id');

        return $sorted->whereNull('parent_id')->values()->map(fn (Comment $c) => [
            ...$c->card($viewer),
            'replies' => ($replies->get($c->id) ?? collect())->values()->map(fn (Comment $r) => $r->card($viewer))->all(),
        ])->all();
    }
}

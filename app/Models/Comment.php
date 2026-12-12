<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['commentable_type', 'commentable_id', 'user_id', 'body'])]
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
            'author' => $this->user->name,
            'author_person_id' => $this->user->person_id,
            'at' => $this->created_at->toIso8601String(),
            'can_delete' => $viewer && ($viewer->id === $this->user_id || $viewer->isAdmin()),
        ];
    }
}

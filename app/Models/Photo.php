<?php

namespace App\Models;

use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A photo or short video clip in an event's album, or (with no event) a family photo on
 * someone's page. Stored privately and served through the app.
 */
#[Fillable(['event_id', 'uploaded_by', 'kind', 'mime', 'disk', 'path', 'thumb_path', 'width', 'height', 'caption', 'taken_on'])]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['taken_on' => 'date'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsToMany<Person, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class)->withPivot('tagged_by');
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->oldest();
    }

    /**
     * An event's photos are seen by everyone who can see the event; family
     * photos (no event) by everyone signed in.
     *
     * @param  Builder<Photo>  $query
     * @return Builder<Photo>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('event_id')
            ->orWhereIn('event_id', Event::query()->visibleTo($user)->select('id')));
    }

    /**
     * @return array<string, mixed>
     */
    public function card(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'mime' => $this->mime,
            'at' => $this->created_at?->toIso8601String(),
            'thumb' => $this->thumb_path ? route('photos.file', [$this, 'thumb']) : null,
            'src' => route('photos.file', $this),
            'w' => $this->width,
            'h' => $this->height,
            'caption' => $this->caption,
            'event' => $this->event ? ['id' => $this->event->id, 'title' => $this->event->title] : null,
        ];
    }
}

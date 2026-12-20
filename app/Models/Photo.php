<?php

namespace App\Models;

use App\Enums\Screening;
use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A photo or short video clip in an event's album, in a moment, or both.
 * Stored privately and served through the app, and only once the image
 * filter has cleared it (or a host has released it).
 */
#[Fillable([
    'event_id', 'moment_id', 'uploaded_by', 'kind', 'mime', 'disk', 'path', 'thumb_path', 'width', 'height', 'caption', 'taken_on',
    'screening', 'screening_note', 'reviewed_by', 'reviewed_at',
])]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['taken_on' => 'date', 'reviewed_at' => 'datetime', 'screening' => Screening::class];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Moment, $this> */
    public function moment(): BelongsTo
    {
        return $this->belongsTo(Moment::class);
    }

    public function isShown(): bool
    {
        return $this->screening !== Screening::Held;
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
     * Held photos are seen by no one. An event's photos are seen by everyone
     * who can see the event, a moment's by the moment's audience. A photo
     * with neither (from before Memories) by everyone signed in.
     *
     * @param  Builder<Photo>  $query
     * @return Builder<Photo>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereIn('screening', Screening::shown())
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $loose) => $loose->whereNull('event_id')->whereNull('moment_id'))
                ->orWhereIn('event_id', Event::query()->visibleTo($user)->select('id'))
                ->orWhere(fn (Builder $m) => $m->whereNull('event_id')
                    ->whereIn('moment_id', Moment::query()->visibleTo($user)->select('id'))));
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
            'moment_id' => $this->moment_id,
        ];
    }
}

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
    'event_id', 'moment_id', 'chapter_id', 'batch_id', 'uploaded_by', 'kind', 'mime', 'disk', 'path', 'thumb_path', 'width', 'height', 'caption', 'taken_on', 'taken_at',
    'highlight', 'score', 'sharpness', 'fingerprint', 'look',
    'screening', 'screening_note', 'reviewed_by', 'reviewed_at', 'hidden_at', 'hidden_by',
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
        return [
            'taken_on' => 'date',
            'taken_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'hidden_at' => 'datetime',
            'highlight' => 'boolean',
            'look' => 'array',
            'screening' => Screening::class,
        ];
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

    /** @return BelongsTo<Chapter, $this> */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    /** @return BelongsToMany<User, $this> Everyone who hearted it. Hearts are public, not a private list. */
    public function hearts(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'hearts')->withPivot('created_at');
    }

    public function isShown(): bool
    {
        return ! in_array($this->screening, [Screening::Held, Screening::Draft], true);
    }

    public function isDraft(): bool
    {
        return $this->screening === Screening::Draft;
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /**
     * Who still sees a photo someone in it hid: the person who hid it, the
     * uploader, the event's host and admins. Nobody else.
     */
    public function hiddenFrom(User $user): bool
    {
        return $this->isHidden()
            && ! $user->isAdmin()
            && $this->hidden_by !== $user->id
            && $this->uploaded_by !== $user->id
            && $this->event?->host_id !== $user->id;
    }

    /**
     * Anyone named in the photo can hide it, and for a child the adults in
     * the child's household can. No asking the uploader or a host.
     */
    public function canBeHiddenBy(User $user): bool
    {
        $me = $user->person;
        if (! $me) {
            return false;
        }

        return $this->people->contains(fn (Person $p) => $p->id === $me->id
            || ($me->household_id && $p->household_id === $me->household_id && $me->isAdult() && ! $p->isAdult()));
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
     * Held photos are seen by no one, and a photo someone in it hid only by
     * the few who still see it ({@see hiddenFrom()}). An event's photos are seen by everyone
     * who can see the event, a moment's by the moment's audience. A photo
     * with neither (from before Memories) by everyone signed in.
     *
     * @param  Builder<Photo>  $query
     * @return Builder<Photo>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereIn('screening', Screening::shown())
            ->when(! $user->isAdmin(), fn (Builder $q) => $q->where(fn (Builder $h) => $h
                ->whereNull('hidden_at')
                ->orWhere('hidden_by', $user->id)
                ->orWhere('uploaded_by', $user->id)
                ->orWhereIn('event_id', Event::query()->where('host_id', $user->id)->select('id'))))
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
            'chapter_id' => $this->chapter_id,
            'hearts' => $this->hearts_count ?? null,
            'comments' => $this->comments_count ?? null,
            'hidden' => $this->isHidden(),
        ];
    }
}

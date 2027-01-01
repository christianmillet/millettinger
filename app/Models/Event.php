<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\Screening;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'title', 'description', 'starts_at', 'ends_at', 'all_day', 'location', 'address', 'stream_url', 'is_virtual',
    'cover_path', 'cover_photo_id', 'rsvp_deadline', 'status', 'host_id',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'rsvp_deadline' => 'datetime',
            'all_day' => 'boolean',
            'is_virtual' => 'boolean',
            'status' => EventStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /** @return BelongsToMany<Person, $this> Who the day is for: the birthday boy, the bride and groom. */
    public function honorees(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'event_honorees');
    }

    /** @return HasMany<EventInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(EventInvitation::class);
    }

    /** @return HasMany<Rsvp, $this> */
    public function rsvps(): HasMany
    {
        return $this->hasMany(Rsvp::class);
    }

    /** @return HasMany<Photo, $this> The album, without anything the image filter is holding back or someone in it hid. */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->whereIn('screening', Screening::shown())->whereNull('hidden_at')->latest();
    }

    /** @return HasMany<Chapter, $this> */
    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class)->orderBy('position')->orderBy('id');
    }

    /** @return BelongsTo<Photo, $this> The photo or clip the host picked to open the album on. */
    public function coverPhoto(): BelongsTo
    {
        return $this->belongsTo(Photo::class, 'cover_photo_id');
    }

    /**
     * The event's face everywhere (event page, album, calendar, home): the
     * host's pick from the album, or the invitation graphic until they pick.
     * Places that can only show a picture ask for a still, and get the
     * invitation graphic when the pick is a clip.
     */
    public function coverUrl(bool $still = true): ?string
    {
        $photo = $this->coverPick();
        if ($photo && (! $still || $photo->kind === 'photo')) {
            return route('photos.file', $photo);
        }

        return $this->cover_path ? route('events.cover', $this) : null;
    }

    /** The cover pick, unless it has since been held back or hidden by someone in it. */
    public function coverPick(): ?Photo
    {
        $photo = $this->cover_photo_id ? $this->coverPhoto : null;

        return $photo && $photo->isShown() && ! $photo->isHidden() ? $photo : null;
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->oldest();
    }

    public function isInvited(?Person $person): bool
    {
        return $person !== null && $this->rsvps()->where('person_id', $person->id)->exists();
    }

    /**
     * Where the event is in its life: the invitation before, the live page
     * while it's on (from an hour before), the memory after.
     */
    public function phase(): string
    {
        $end = $this->ends_at ?? ($this->all_day ? $this->starts_at->copy()->endOfDay() : $this->starts_at->copy()->addHours(4));

        return match (true) {
            now()->lt($this->starts_at->copy()->subHour()) => 'before',
            now()->lte($end) => 'during',
            default => 'after',
        };
    }

    /** @return array<string, mixed> What a tile or calendar cell needs; my_status when the viewer's RSVP is loaded. */
    public function card(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'day' => $this->starts_at->toDateString(),
            'time' => $this->all_day ? null : $this->starts_at->format('g:i A'),
            'all_day' => $this->all_day,
            'location' => $this->location,
            'is_virtual' => $this->is_virtual,
            'status' => $this->status->value,
            'cover_url' => $this->coverUrl(),
            'my_status' => $this->relationLoaded('rsvps') ? $this->rsvps->first()?->status->value : null,
        ];
    }

    public function acceptsRsvps(): bool
    {
        return $this->status === EventStatus::Published
            && $this->starts_at->isFuture()
            && ($this->rsvp_deadline === null || $this->rsvp_deadline->isFuture());
    }

    /**
     * The events a user may see: admins see all; everyone else sees the ones
     * they host and the published ones they (as a person) are invited to.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('host_id', $user->id)
                ->orWhere(fn (Builder $invited) => $invited
                    ->where('status', '!=', EventStatus::Draft->value)
                    ->whereHas('rsvps', fn (Builder $r) => $r->where('person_id', $user->person_id ?? 0)));
        });
    }
}

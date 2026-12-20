<?php

namespace App\Models;

use App\Enums\Audience;
use App\Enums\MomentKind;
use App\Enums\Screening;
use App\Support\Reach;
use Database\Factories\MomentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A moment: something that happened, on a date (exact or rough), to certain
 * people, in a place, with photos and a few words. A new puppy, a night at
 * the theater, an engagement. Events stay their own thing; past events and
 * moments meet on the same timelines.
 */
#[Fillable([
    'title', 'story', 'kind', 'happened_on', 'date_precision', 'audience',
    'event_id', 'place_id', 'owner_type', 'owner_id', 'posted_by',
])]
class Moment extends Model
{
    /** @use HasFactory<MomentFactory> */
    use HasFactory;

    public const PRECISIONS = ['day', 'month', 'year', 'about'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'happened_on' => 'date',
            'kind' => MomentKind::class,
            'audience' => Audience::class,
        ];
    }

    /** @return BelongsToMany<Person, $this> Everyone in it; the pivot's role is "about" or "there". */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class)->withPivot('role');
    }

    /** @return BelongsToMany<Tribe, $this> The tribes it is shared with. */
    public function tribes(): BelongsToMany
    {
        return $this->belongsToMany(Tribe::class);
    }

    /** @return BelongsToMany<Pet, $this> */
    public function pets(): BelongsToMany
    {
        return $this->belongsToMany(Pet::class);
    }

    /** @return HasMany<Photo, $this> Only the ones the image filter cleared or a host released. */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->whereIn('screening', Screening::shown())->oldest('id');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return MorphTo<Model, $this> What a milestone belongs to: a person, a household, a tribe or an event. */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->oldest();
    }

    /**
     * The moments a user may see. Their own, always. A moment inside an event
     * follows the event's guest list. Otherwise by audience: everyone; the
     * people in it and their households (a pet's household counts); the
     * tribes it is shared with, sub-tribes included; or just the poster.
     *
     * @param  Builder<Moment>  $query
     * @return Builder<Moment>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $reach = Reach::of($user);

        return $query->where(fn (Builder $q) => $q
            ->where('posted_by', $user->id)
            ->orWhere(fn (Builder $e) => $e->whereNotNull('event_id')
                ->whereIn('event_id', Event::query()->visibleTo($user)->select('id')))
            ->orWhere(fn (Builder $loose) => $loose->whereNull('event_id')->where(fn (Builder $a) => $a
                ->where('audience', Audience::Everyone->value)
                ->orWhere(fn (Builder $p) => $p
                    ->whereIn('audience', [Audience::People->value, Audience::Tribes->value])
                    ->where(fn (Builder $in) => $in
                        ->whereHas('people', fn (Builder $x) => $x->whereIn('people.id', $reach->people))
                        ->orWhereHas('pets', fn (Builder $x) => $x->whereIn('pets.id', $reach->pets))))
                ->orWhere(fn (Builder $t) => $t->where('audience', Audience::Tribes->value)
                    ->whereHas('tribes', fn (Builder $x) => $x->whereIn('tribes.id', $reach->tribes))))));
    }

    /** "December 14, 2026", "December 2026", "2026", "about 1987". */
    public function when(): string
    {
        return match ($this->date_precision) {
            'month' => $this->happened_on->format('F Y'),
            'year' => $this->happened_on->format('Y'),
            'about' => 'about '.$this->happened_on->format('Y'),
            default => $this->happened_on->format('F j, Y'),
        };
    }

    public function audienceLabel(): string
    {
        if ($this->event_id) {
            return Audience::Event->label();
        }
        if ($this->audience === Audience::Tribes) {
            $names = $this->tribes->pluck('name')->join(', ', ' and ');

            return $names ? "{$names}, and the people in it" : Audience::Tribes->label();
        }

        return $this->audience->label();
    }

    /**
     * What a card on a timeline needs. Expects people, pets, place and
     * photos to be loaded.
     *
     * @return array<string, mixed>
     */
    public function card(): array
    {
        $lead = $this->photos->first();

        return [
            'type' => 'moment',
            'id' => $this->id,
            'title' => $this->title,
            'story' => $this->story,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'milestone' => $this->kind->isMilestone(),
            'date' => $this->happened_on->toDateString(),
            'when' => $this->when(),
            'precision' => $this->date_precision,
            'place' => $this->place?->name,
            'about' => $this->people->where('pivot.role', 'about')->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName(), 'avatar' => $p->avatarUrl()])->values(),
            'there' => $this->people->where('pivot.role', 'there')->map(fn (Person $p) => ['id' => $p->id, 'name' => $p->displayName(), 'avatar' => $p->avatarUrl()])->values(),
            'pets' => $this->pets->map->chip()->values(),
            'cover' => $lead ? ($lead->thumb_path ? route('photos.file', [$lead, 'thumb']) : null) : null,
            'covers' => $this->photos->where('kind', 'photo')->take(4)->map(fn (Photo $p) => route('photos.file', [$p, 'thumb']))->values(),
            'count' => $this->photos->count(),
            'event' => $this->event_id ? ['id' => $this->event_id, 'title' => $this->event?->title] : null,
        ];
    }
}

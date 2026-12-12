<?php

namespace App\Models;

use App\Enums\EventStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'title', 'description', 'starts_at', 'ends_at', 'all_day', 'location', 'address',
    'cover_path', 'rsvp_deadline', 'status', 'host_id',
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
            'status' => EventStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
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

    public function isInvited(?Person $person): bool
    {
        return $person !== null && $this->rsvps()->where('person_id', $person->id)->exists();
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

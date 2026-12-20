<?php

namespace App\Models;

use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Everyone in the family's world, whether or not they have a login: a
 * grandmother without email, a newborn, someone who has passed. A login
 * ({@see User}) is optional and sits on top.
 */
#[Fillable([
    'first_name', 'last_name', 'nickname', 'maiden_name', 'birth_date', 'death_date',
    'deceased', 'email', 'phone', 'bio', 'avatar_path', 'household_id', 'created_by',
])]
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory;

    protected $table = 'people';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'death_date' => 'date',
            'deceased' => 'boolean',
        ];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /** @return HasMany<Relationship, $this> */
    public function relationships(): HasMany
    {
        return $this->hasMany(Relationship::class);
    }

    /** @return BelongsToMany<Tribe, $this> */
    public function tribes(): BelongsToMany
    {
        return $this->belongsToMany(Tribe::class);
    }

    /** @return HasMany<Rsvp, $this> */
    public function rsvps(): HasMany
    {
        return $this->hasMany(Rsvp::class);
    }

    /** @return BelongsToMany<Photo, $this> */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class);
    }

    /** @return BelongsToMany<Moment, $this> The moments they are in, about them or with them there. */
    public function moments(): BelongsToMany
    {
        return $this->belongsToMany(Moment::class)->withPivot('role');
    }

    /** Grown up enough to speak for a household: 18 or over, or no birthday on file. */
    public function isAdult(): bool
    {
        return $this->birth_date === null || $this->birth_date->diffInYears(now()) >= 18;
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('people.avatar', $this) : null;
    }

    /** "Bob Millet", or "Bobby Millet" when he goes by a nickname. */
    public function displayName(): string
    {
        return trim(($this->nickname ?: $this->first_name).' '.$this->last_name);
    }
}

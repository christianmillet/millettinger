<?php

namespace App\Models;

use App\Support\SharedNames;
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
    'first_name', 'middle_name', 'last_name', 'nickname', 'name_note', 'maiden_name', 'birth_date', 'death_date', 'death_year',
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

    protected static function booted(): void
    {
        static::saved(fn () => app(SharedNames::class)->forget());
        static::deleted(fn () => app(SharedNames::class)->forget());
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
        return self::shownName($this->first_name, $this->nickname, $this->last_name);
    }

    public static function shownName(?string $first, ?string $nickname, ?string $last): string
    {
        return trim(($nickname ?: $first).' '.$last);
    }

    /** What to call them in a sentence: "Bill Patrick", never cut at the space. */
    public function shortName(): string
    {
        return (string) ($this->nickname ?: $this->first_name);
    }

    /** "William Patrick Millet": the name in full, whatever they go by. */
    public function fullName(): string
    {
        return collect([$this->first_name, $this->middle_name, $this->last_name])->filter()->join(' ');
    }

    public function sharesName(): bool
    {
        return app(SharedNames::class)->has($this);
    }

    /**
     * The name as others read it: "Chris Millet", or "Chris Millet (Jeff's son)"
     * while someone else here goes by the same name.
     */
    public function label(): string
    {
        return $this->displayName().($this->name_note && $this->sharesName() ? " ({$this->name_note})" : '');
    }
}

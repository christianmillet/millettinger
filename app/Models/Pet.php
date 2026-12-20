<?php

namespace App\Models;

use Database\Factories\PetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A household's pet. It gets a small page and a story of its own, and shows
 * up in moments, but it stays off the family tree.
 */
#[Fillable(['household_id', 'name', 'species', 'breed', 'born_on', 'joined_on', 'died_on', 'bio', 'avatar_path', 'created_by'])]
class Pet extends Model
{
    /** @use HasFactory<PetFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['born_on' => 'date', 'joined_on' => 'date', 'died_on' => 'date'];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return BelongsToMany<Moment, $this> */
    public function moments(): BelongsToMany
    {
        return $this->belongsToMany(Moment::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('pets.avatar', $this) : null;
    }

    /** An adult in the pet's household, or a host. */
    public function canBeEditedBy(User $user): bool
    {
        return $user->canHost() || ($user->person && $user->person->household_id === $this->household_id && $user->person->isAdult());
    }

    /** @return array<string, mixed> */
    public function chip(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'species' => $this->species, 'avatar' => $this->avatarUrl(), 'gone' => $this->died_on !== null];
    }
}

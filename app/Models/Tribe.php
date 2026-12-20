<?php

namespace App\Models;

use Database\Factories\TribeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A tribe: the family's word for its circles. The Millet tribe holds the Jeff
 * Millet tribe; the Ettinger tribe holds Ettinger Illinois and Ettinger
 * Florida; the Lopez tribe is related to the Millets without being inside
 * them. Friends belong too, so it is not a bloodline. Everyone in a sub-tribe
 * counts as part of the tribes above it.
 */
#[Fillable(['parent_id', 'name', 'slug', 'description', 'cover_path', 'created_by'])]
class Tribe extends Model
{
    /** @use HasFactory<TribeFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Tribe $tribe) {
            if (! $tribe->slug) {
                $base = Str::slug($tribe->name) ?: 'tribe';
                $slug = $base;
                for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
                    $slug = "{$base}-{$i}";
                }
                $tribe->slug = $slug;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsToMany<Person, $this> The tribe's own members, not its sub-tribes'. */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Person::class)->withPivot('is_steward');
    }

    /** @return BelongsTo<Tribe, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Tribe::class, 'parent_id');
    }

    /** @return HasMany<Tribe, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Tribe::class, 'parent_id')->orderBy('name');
    }

    /** @return BelongsToMany<Tribe, $this> Related tribes; links are stored both ways. */
    public function related(): BelongsToMany
    {
        return $this->belongsToMany(Tribe::class, 'tribe_links', 'tribe_id', 'related_id')->withPivot('note')->orderBy('name');
    }

    /** Relate two tribes, both directions. */
    public static function relate(Tribe $a, Tribe $b, ?string $note = null): void
    {
        if ($a->is($b)) {
            return;
        }
        foreach ([[$a->id, $b->id], [$b->id, $a->id]] as [$from, $to]) {
            DB::table('tribe_links')->updateOrInsert(['tribe_id' => $from, 'related_id' => $to], ['note' => $note]);
        }
    }

    public static function unrelate(Tribe $a, Tribe $b): void
    {
        DB::table('tribe_links')->where(fn ($q) => $q->where('tribe_id', $a->id)->where('related_id', $b->id))
            ->orWhere(fn ($q) => $q->where('tribe_id', $b->id)->where('related_id', $a->id))->delete();
    }

    /** @return Collection<int, int> This tribe and every tribe inside it, at any depth. */
    public function selfAndDescendantIds(): Collection
    {
        $ids = collect([$this->id]);
        $frontier = [$this->id];
        while ($frontier) {
            $frontier = static::query()->whereIn('parent_id', $frontier)->whereNotIn('id', $ids)->pluck('id')->all();
            $ids = $ids->merge($frontier);
        }

        return $ids->map(fn ($id) => (int) $id)->values();
    }

    /** @return Collection<int, Tribe> From the top tribe down to this one's parent. */
    public function ancestors(): Collection
    {
        $chain = collect();
        $seen = [$this->id];
        $at = $this->parent;
        while ($at && ! in_array($at->id, $seen, true)) {
            $chain->prepend($at);
            $seen[] = $at->id;
            $at = $at->parent;
        }

        return $chain;
    }

    /** @return Collection<int, int> Everyone in the tribe, sub-tribes included. */
    public function everyoneIds(): Collection
    {
        return DB::table('person_tribe')->whereIn('tribe_id', $this->selfAndDescendantIds())
            ->distinct()->pluck('person_id')->map(fn ($id) => (int) $id)->values();
    }

    public function isSteward(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }

        return $user->person_id !== null && DB::table('person_tribe')
            ->whereIn('tribe_id', $this->ancestors()->pluck('id')->push($this->id))
            ->where('person_id', $user->person_id)->where('is_steward', true)->exists();
    }

    /** @return array<string, mixed> */
    public function chip(): array
    {
        return ['id' => $this->id, 'slug' => $this->slug, 'name' => $this->name,
            'cover' => $this->cover_path ? route('tribes.cover', $this) : null];
    }
}

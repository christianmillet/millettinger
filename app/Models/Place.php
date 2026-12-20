<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Where something happened: the theater, Grandma's house, the lake. */
#[Fillable(['name', 'address', 'lat', 'lng', 'created_by'])]
class Place extends Model
{
    /** The place called this, made the first time someone names it. */
    public static function named(?string $name, ?User $by = null): ?self
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return static::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? static::create(['name' => $name, 'created_by' => $by?->id]);
    }

    /** @return HasMany<Moment, $this> */
    public function moments(): HasMany
    {
        return $this->hasMany(Moment::class);
    }
}

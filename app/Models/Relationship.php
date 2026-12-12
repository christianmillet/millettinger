<?php

namespace App\Models;

use App\Support\Family;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One direction of a family link: "relative is person's {relation}".
 * Always written in pairs by {@see Family::link()}.
 */
#[Fillable(['person_id', 'relative_id', 'relation', 'created_by', 'confirmed_at'])]
class Relationship extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function relative(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'relative_id');
    }
}

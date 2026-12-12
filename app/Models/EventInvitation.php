<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One line of a guest list as the host built it: a person, a household or a group. */
#[Fillable(['event_id', 'invitee_type', 'invitee_id'])]
class EventInvitation extends Model
{
    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return MorphTo<Model, $this> */
    public function invitee(): MorphTo
    {
        return $this->morphTo();
    }
}

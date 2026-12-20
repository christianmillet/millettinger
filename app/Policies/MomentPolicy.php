<?php

namespace App\Policies;

use App\Models\Moment;
use App\Models\User;
use App\Support\Reach;

class MomentPolicy
{
    public function view(User $user, Moment $moment): bool
    {
        return Moment::query()->visibleTo($user)->whereKey($moment->id)->exists();
    }

    /** The poster, or an admin. */
    public function update(User $user, Moment $moment): bool
    {
        return $user->isAdmin() || $moment->posted_by === $user->id;
    }

    public function delete(User $user, Moment $moment): bool
    {
        return $this->update($user, $moment);
    }

    /**
     * "Add yours": the poster, anyone in it (or a parent in their household),
     * and for a moment inside an event, any guest.
     */
    public function addPhotos(User $user, Moment $moment): bool
    {
        if (! $this->view($user, $moment)) {
            return false;
        }

        return $this->update($user, $moment)
            || $moment->event_id !== null
            || $moment->people()->whereIn('people.id', Reach::of($user)->people)->exists();
    }

    /** Anyone in it can take their own tag off; a parent in the household answers for a child. */
    public function untag(User $user, Moment $moment): bool
    {
        return $this->view($user, $moment);
    }
}

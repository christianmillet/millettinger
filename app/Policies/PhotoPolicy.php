<?php

namespace App\Policies;

use App\Models\Photo;
use App\Models\User;

class PhotoPolicy
{
    /** An album photo follows its event; a family photo is for everyone signed in. */
    public function view(User $user, Photo $photo): bool
    {
        return $photo->event === null || $user->can('view', $photo->event);
    }

    /** The uploader, the event's host, or an admin. */
    public function update(User $user, Photo $photo): bool
    {
        return $user->isAdmin()
            || $photo->uploaded_by === $user->id
            || ($photo->event && $photo->event->host_id === $user->id);
    }

    public function delete(User $user, Photo $photo): bool
    {
        return $this->update($user, $photo);
    }
}

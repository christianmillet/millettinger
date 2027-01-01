<?php

namespace App\Policies;

use App\Models\Photo;
use App\Models\User;

class PhotoPolicy
{
    /**
     * A draft is seen only by whoever is sorting it, and a held photo only
     * by hosts, to review it. Otherwise an album
     * photo follows its event, a moment's photo its moment, and a loose
     * photo from before Memories is for everyone signed in.
     */
    public function view(User $user, Photo $photo): bool
    {
        if ($photo->isDraft()) {
            return $photo->uploaded_by === $user->id;
        }
        if (! $photo->isShown()) {
            return $this->review($user);
        }
        if ($photo->hiddenFrom($user)) {
            return false;
        }
        if ($photo->event) {
            return $user->can('view', $photo->event);
        }

        return $photo->moment === null || $user->can('view', $photo->moment);
    }

    /** The uploader, the event's host, the moment's poster, or an admin. */
    public function update(User $user, Photo $photo): bool
    {
        return $user->isAdmin()
            || $photo->uploaded_by === $user->id
            || ($photo->event && $photo->event->host_id === $user->id)
            || ($photo->moment && $photo->moment->posted_by === $user->id);
    }

    /** Which chapter a photo sits in: the host, or whoever added it. */
    public function move(User $user, Photo $photo): bool
    {
        return $this->update($user, $photo);
    }

    /** Hiding is for the people in it; showing it again only for whoever hid it. */
    public function hide(User $user, Photo $photo): bool
    {
        return $this->view($user, $photo) && ! $photo->isHidden() && $photo->canBeHiddenBy($user);
    }

    public function unhide(User $user, Photo $photo): bool
    {
        return $photo->isHidden() && $photo->hidden_by === $user->id;
    }

    public function delete(User $user, Photo $photo): bool
    {
        if ($photo->isDraft()) {
            return $photo->uploaded_by === $user->id;
        }

        return $this->update($user, $photo) || (! $photo->isShown() && $this->review($user));
    }

    /** Hosts and admins look at what the image filter held back, and release what it got wrong. */
    public function review(User $user): bool
    {
        return $user->canHost();
    }
}

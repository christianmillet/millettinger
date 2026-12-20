<?php

namespace App\Policies;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    /** Invitees see published events; the host and admins see everything. */
    public function view(User $user, Event $event): bool
    {
        if ($this->update($user, $event)) {
            return true;
        }

        return $event->status !== EventStatus::Draft && $event->isInvited($user->person);
    }

    public function create(User $user): bool
    {
        return $user->canHost();
    }

    public function update(User $user, Event $event): bool
    {
        return $user->isAdmin() || ($user->canHost() && $event->host_id === $user->id);
    }

    /** Only invitees answer, and only while the event takes answers. */
    public function rsvp(User $user, Event $event): bool
    {
        return $event->acceptsRsvps() && $event->isInvited($user->person);
    }
}

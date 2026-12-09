<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\User;

class ChannelPolicy
{
    /**
     * Whether the user may view / read the channel.
     */
    public function view(User $user, Channel $channel): bool
    {
        return $this->isMember($user, $channel);
    }

    /**
     * Whether the user may post messages into the channel.
     */
    public function post(User $user, Channel $channel): bool
    {
        return $user->isActive() && $this->isMember($user, $channel);
    }

    /**
     * Whether the user may administer the channel (manage members, retention).
     */
    public function administer(User $user, Channel $channel): bool
    {
        if ($user->isDepartmentAdmin()) {
            return $channel->department_id !== null
                && $channel->department_id === $user->department_id;
        }

        return false; // Super Admin handled by Gate::before
    }

    private function isMember(User $user, Channel $channel): bool
    {
        return $channel->members()->where('users.id', $user->id)->exists();
    }
}

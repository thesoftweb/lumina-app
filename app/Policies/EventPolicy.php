<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;
use App\Policies\Concerns\HandlesBulkActions;

class EventPolicy
{
    use HandlesBulkActions;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['teacher', 'secretary', 'admin']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Event $event): bool
    {
        // Teachers can view events of their classrooms
        if ($user->hasRole('teacher')) {
            return $user->teacher !== null && $event->classrooms()
                ->whereHas('teachers', fn ($query) => $query->whereKey($user->teacher->id))
                ->exists();
        }

        // The school office and admins can view any event
        return $user->hasAnyRole(['secretary', 'admin']);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        // Only secretaries and admins can create events
        return $user->hasAnyRole(['secretary', 'admin']);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Event $event): bool
    {
        // Only secretaries and admins can update events
        return $user->hasAnyRole(['secretary', 'admin']);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Event $event): bool
    {
        // Only admins can delete events
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Event $event): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Event $event): bool
    {
        return $user->hasRole('admin');
    }
}

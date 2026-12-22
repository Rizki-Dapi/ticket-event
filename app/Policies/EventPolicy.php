<?php

namespace App\Policies;

use App\Enums\RoleEnum;
use App\Models\Event;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class EventPolicy
{
    private const DENIED = 'You do not have permission for this access.';

    /**
     * Determine whether the user can view any models.
     */
    public function viewAnySales(User $user): Response
    {
        return in_array($user->role->name, [RoleEnum::ORGANIZER, RoleEnum::ADMIN], true)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function viewSales(User $user, Event $event): Response
    {
        $allowed = $user->role->name === RoleEnum::ADMIN
            || ($user->role->name === RoleEnum::ORGANIZER && $event->created_by === $user->id);

        return $allowed ? Response::allow() : Response::deny(self::DENIED);
    }

    public function viewReport(User $user, Event $event): Response
    {
        $allowed = $user->role->name === RoleEnum::ORGANIZER && $event->created_by === $user->id;

        return $allowed ? Response::allow() : Response::deny(self::DENIED);
    }

    public function viewEventOwn(User $user): Response
    {
        return $user->role->name === RoleEnum::ORGANIZER
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can create models.
     */
    public function createEvent(User $user): Response
    {
        return $user->role->name === RoleEnum::ORGANIZER
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function updateEventByOrganizer(User $user, Event $event): Response
    {
        return $user->role->name === RoleEnum::ORGANIZER && $event->created_by === $user->id
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    public function updateEventByAdmin(User $user): Response
    {
        return $user->role->name === RoleEnum::ADMIN
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Event $event): Response
    {
        return $user->role->name === RoleEnum::ADMIN
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Event $event): Response
    {
        return $user->role->name === RoleEnum::ADMIN
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Event $event): bool
    {
        return false;
    }
}

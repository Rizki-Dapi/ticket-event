<?php

namespace App\Policies;

use App\Enums\RoleEnum;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TicketTypePolicy
{
    private const DENIED = 'You do not have permission for this access.';

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TicketType $ticketType): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function createTicketType(User $user): Response
    {
        return $user->role->name === RoleEnum::ORGANIZER
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function updateTicketType(User $user): Response
    {
        return $user->role->name === RoleEnum::ORGANIZER
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    public function updateTicketTypeStatus(User $user): Response
    {
        return $user->role->name === RoleEnum::ORGANIZER
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    public function updateCancelTicketType(User $user): Response
    {
        return $user->role->name === RoleEnum::ADMIN
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TicketType $ticketType): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, TicketType $ticketType): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, TicketType $ticketType): bool
    {
        return false;
    }
}

<?php

namespace App\Policies;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    private const DENIED = 'You do not have permission for this access.';

    private function isAdmin(User $user): bool
    {
        return $user->role?->name === RoleEnum::ADMIN;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAnyUser(User $user): Response
    {
        return $this->isAdmin($user)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function viewUser(User $user, User $model): Response
    {
        return $this->isAdmin($user) || $user->id === $model->id
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can create models.
     */
    public function createAdmin(User $user): Response
    {
        return $this->isAdmin($user)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    public function createOrganizer(User $user): Response
    {
        return $this->isAdmin($user)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function updateUser(User $user, User $model): Response
    {
        return $this->isAdmin($user) || $user->id === $model->id
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function deleteUser(User $user, User $model): Response
    {
        return $this->isAdmin($user) && $user->id !== $model->id
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): Response
    {
        return $this->isAdmin($user)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}

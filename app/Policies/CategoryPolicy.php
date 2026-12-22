<?php

namespace App\Policies;

use App\Enums\RoleEnum;
use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CategoryPolicy
{
    private const DENIED = 'You do not have permission for this access.';

    private function isAdmin(User $user): bool
    {
        return $user->role?->name === RoleEnum::ADMIN;
    }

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
    public function view(User $user, Category $category): bool
    {
        return false;
    }

    /**
     * Determine whether the user can create models.
     */
    public function createCategory(User $user): Response
    {
        return $this->isAdmin($user)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function updateCategory(User $user, Category $category): Response
    {
        return $this->isAdmin($user)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function deleteCategory(User $user, Category $category): Response
    {
        return $this->isAdmin($user)
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Category $category): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Category $category): bool
    {
        return false;
    }
}

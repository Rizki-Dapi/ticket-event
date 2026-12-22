<?php

namespace App\Policies;

use App\Enums\RoleEnum;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    private const DENIED = 'You do not have permission for this access.';

    /**
     * Determine whether the user can view any models.
     */
    public function viewAnyOrderAdmin(User $user): Response
    {
        return $user->role->name === RoleEnum::ADMIN
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Order $order): Response
    {
        return $order->user_id === $user->id
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    public function checkout(User $user, Order $order): Response
    {
        return $order->user_id === $user->id
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can create models.
     */
    public function createOrder(User $user): Response
    {
        return $user->role->name === RoleEnum::CUSTOMER
            ? Response::allow()
            : Response::deny(self::DENIED);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Order $order): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Order $order): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Order $order): bool
    {
        return false;
    }
}

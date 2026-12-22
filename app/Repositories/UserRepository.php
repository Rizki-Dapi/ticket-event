<?php

namespace App\Repositories;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Repositories\Interfaces\UserRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Override;

class UserRepository implements UserRepositoryInterface
{
    public function findById(int $id): ?User
    {
        return User::find($id);
    }

    #[Override]
    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    #[Override]
    public function findTrashedUserById(int $id): ?User
    {
        return User::onlyTrashed()->findOrFail($id);
    }

    #[Override]
    public function findTrashedUserByEmail(string $email): ?User
    {
        return User::onlyTrashed()
            ->where('email', $email)
            ->firstOrFail();
    }

    #[Override]
    public function paginateUserRoleOrganizer(?string $search = null, int $perPage = 10): LengthAwarePaginator
    {
        return User::query()
            ->whereHas(
                'role',
                fn ($query) => $query->where('name', RoleEnum::ORGANIZER->value)
            )
            ->when(
                $search,
                fn ($query, $search) => $query
                    ->where('name', 'ILIKE', "%{$search}%")
            )
            ->latest()
            ->paginate($perPage);
    }

    #[Override]
    public function paginateUserRoleAdmin(?string $search = null, int $perPage = 10): LengthAwarePaginator
    {
        return User::query()
            ->whereHas(
                'role',
                fn ($query) => $query->where('name', RoleEnum::ADMIN->value)
            )
            ->when(
                $search,
                fn ($query, $search) => $query
                    ->where('name', 'ILIKE', "%{$search}%")
            )
            ->latest()
            ->paginate($perPage);
    }

    #[Override]
    public function create(array $data): User
    {
        return User::create($data);
    }

    #[Override]
    public function update(User $user, array $data): User
    {
        $user->update($data);

        return $user->refresh();
    }

    #[Override]
    public function delete(User $user): void
    {
        $user->delete();
    }

    #[Override]
    public function restore(int $id): bool
    {
        $user = User::onlyTrashed()->findOrFail($id);

        return $user->restore();
    }
}

<?php

namespace App\Services;

use App\Enums\RoleEnum;
use App\Exceptions\DeleteException;
use App\Exceptions\UpdateException;
use App\Models\User;
use App\Repositories\Interfaces\LogRepositoryInterface;
use App\Repositories\Interfaces\RoleRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class UserService
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly LogRepositoryInterface $logRepository,
    ) {}

    public function addAdmin(array $data): User
    {
        $role = $this->roleRepository->findByName(RoleEnum::ADMIN->value);

        $user = $this->userRepository->create([
            ...$data,
            'role_id' => $role->id,
        ]);

        $this->logRepository->record([
            'action' => 'admin.add_admin',
            'context' => ['user_id' => $user->id],
        ]);

        return $user;
    }

    public function addOrganizer(array $data): User
    {
        $role = $this->roleRepository->findByName(RoleEnum::ORGANIZER->value);

        $user = $this->userRepository->create([
            ...$data,
            'role_id' => $role->id,
        ]);

        $this->logRepository->record([
            'action' => 'admin.add_organizer',
            'context' => ['user_id' => $user->id],
        ]);

        return $user;
    }

    public function findUserWhoForceDeleteByEmail(string $email): User
    {
        return $this->userRepository->findTrashedUserByEmail($email);
    }

    public function paginateOrganizer(?string $search, int $perPage = 10): LengthAwarePaginator
    {
        return $this->userRepository->paginateUserRoleOrganizer($search, $perPage);
    }

    public function paginateAdmin(?string $search, int $perPage = 10): LengthAwarePaginator
    {
        return $this->userRepository->paginateUserRoleAdmin($search, $perPage);
    }

    public function updateAdmin(User $user, array $data): User
    {
        if ($user->role?->name !== RoleEnum::ADMIN) {
            throw new UpdateException(
                'You can only update the data of users who have the admin role.'
            );
        }

        $updated = $this->userRepository->update($user, $data);

        $this->logRepository->record([
            'action' => 'admin.update_data_admin',
            'context' => ['user_id', $updated->id],
        ]);

        return $updated;
    }

    public function deleteAdmin(User $user): void
    {
        if ($user->id === auth('api')->id()) {
            throw new DeleteException(
                'You cannot delete yourself.'
            );
        }

        if ($user->role?->name !== RoleEnum::ADMIN) {
            throw new DeleteException(
                'You can only delete the data of users who have the admin role.'
            );
        }

        $this->userRepository->delete($user);

        $this->logRepository->record([
            'action' => 'admin.delete_other_admin',
            'context' => ['user_id', $user->id],
        ]);
    }

    public function restoreUser(int $id): bool
    {
        $user = $this->userRepository->restore($id);

        $this->logRepository->record([
            'action' => 'admin.restore_user',
            'context' => ['user_id', $id],
        ]);

        return $user;
    }
}

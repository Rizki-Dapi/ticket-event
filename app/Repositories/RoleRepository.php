<?php

namespace App\Repositories;

use App\Models\Role;
use App\Repositories\Interfaces\RoleRepositoryInterface;
use Override;

class RoleRepository implements RoleRepositoryInterface
{
    #[Override]
    public function findByName(string $name): ?Role
    {
        return Role::where('name', $name)->first();
    }
}

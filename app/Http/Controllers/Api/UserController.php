<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\FindDeletedUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserAdminRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;

class UserController extends Controller
{
    public function __construct(private readonly UserService $userService) {}

    public function addAdmin(StoreUserRequest $request): JsonResponse
    {
        Gate::authorize('createAdmin', $request->user());

        $user = $this->userService->addAdmin($request->validated());

        return ResponseHelper::success(
            message: 'Admin created successfully',
            data: new UserResource($user),
            status: 201,
        );
    }

    public function addOrganizer(StoreUserRequest $request): JsonResponse
    {
        Gate::authorize('createOrganizer', $request->user());

        $user = $this->userService->addOrganizer($request->validated());

        return ResponseHelper::success(
            message: 'Organizer created successfully',
            data: new UserResource($user),
            status: 201,
        );
    }

    public function findUserDelete(FindDeletedUserRequest $request): JsonResponse
    {
        Gate::authorize('viewAnyUser', $request->user());

        $user = $this->userService->findUserWhoForceDeleteByEmail($request->validated('email'));

        return ResponseHelper::success(
            message: 'User found successfully',
            data: new UserResource($user),
        );
    }

    public function indexOrganizer(Request $request): JsonResponse
    {
        Gate::authorize('viewAnyUser', $request->user());

        $users = $this->userService->paginateOrganizer(
            search: $request->input('search'),
            perPage: $this->perPage($request)
        );

        return ResponseHelper::paginated($users, UserResource::class, 'Organizer list retrieved successfully');
    }

    public function indexAdmin(Request $request): JsonResponse
    {
        Gate::authorize('viewAnyUser', $request->user());

        $users = $this->userService->paginateAdmin(
            search: $request->input('search'),
            perPage: $this->perPage($request)
        );

        return ResponseHelper::paginated($users, UserResource::class, 'Admin list retrieved successfully');
    }

    public function updateAdmin(UpdateUserAdminRequest $request, User $user): JsonResponse
    {
        Gate::authorize('updateUser', $user);

        $user = $this->userService->updateAdmin($user, $request->validated());

        return ResponseHelper::success(
            message: 'Admin Updated successfully',
            data: new UserResource($user)
        );
    }

    public function deleteAdmin(Request $request, User $user): JsonResponse
    {
        Gate::authorize('deleteUser', $user);

        $this->userService->deleteAdmin($user);

        return ResponseHelper::success(message: 'Admin deleted successfully');
    }

    public function restoreUser(Request $request, User $user): JsonResponse
    {
        Gate::authorize('restore', $user);

        $this->userService->restoreUser($user->id);

        return ResponseHelper::success(message: 'User restored successfully');
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->query('per_page', 10), 1), 50);
    }
}

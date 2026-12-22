<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Catalog\CategoryService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\JsonResponse;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categoryService) {}

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        Gate::authorize('createCategory', Category::class);

        $category = $this->categoryService->create($request->validated());

        return ResponseHelper::success(
            message: 'Category created successfully',
            data: $category,
            status: 201
        );
    }

    public function index(): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Categories retrieved successfully',
            data: CategoryResource::collection($this->categoryService->getCategory())
        );
    }

    public function show(string $slug): JsonResponse
    {
        return ResponseHelper::success(
            message: 'Category retrieved successfully',
            data: new CategoryResource($this->categoryService->findBySlug($slug))
        );
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        Gate::authorize('updateCategory', $category);

        $data = $this->categoryService->updateCategory($category, $request->validated());

        return ResponseHelper::success(
            message: 'Category updated successfully',
            data: new CategoryResource($data)
        );
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('deleteCategory', $category);

        $this->categoryService->deleteCategory($category);

        return ResponseHelper::success(message: 'Category deleted successfully');
    }
}

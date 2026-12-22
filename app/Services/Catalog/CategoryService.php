<?php

namespace App\Services\Catalog;

use App\Exceptions\ResourceInUseException;
use App\Models\Category;
use App\Repositories\Interfaces\Catalog\CategoryRepositoryInterface;
use App\Repositories\Interfaces\LogRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CategoryService
{
    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly LogRepositoryInterface $logRepository,
    ) {}

    public function create(array $data): Category
    {
        $icon = $data['icon'] ?? null;

        $data['slug'] = Str::slug($data['name']);

        if ($icon instanceof UploadedFile) {
            $data['icon'] = $this->storeIcon($icon);
        }

        $category = $this->categoryRepository->create($data);

        $this->logRepository->record([
            'action' => 'admin.create_category',
            'context' => ['category_id' => $category->id],
        ]);

        return $category;
    }

    public function findById(int $categoryId): Category
    {
        return $this->categoryRepository->findById($categoryId);
    }

    public function findBySlug(string $slug): Category
    {
        return $this->categoryRepository->findBySlug($slug)
            ?? throw (new ModelNotFoundException)->setModel(Category::class);
    }

    public function getCategory(): Collection
    {
        return $this->categoryRepository->get();
    }

    public function updateCategory(Category $category, array $data): Category
    {
        $payLoad = [];

        if (array_key_exists('name', $data)) {
            $payLoad['name'] = $data['name'];
            $payLoad['slug'] = Str::slug($data['name']);
        }

        $newIconPath = null;

        if (isset($data['icon']) && $data['icon'] instanceof UploadedFile) {
            $newIconPath = $data['icon']->store('categories', 'public');

            $payLoad['icon'] = $newIconPath;
        }

        try {
            DB::transaction(function () use ($category, $payLoad) {
                if ($payLoad !== []) {
                    $this->categoryRepository->update($category, $payLoad);

                    $this->logRepository->record([
                        'action' => 'admin.updated_category',
                        'context' => ['category_id' => $category->id],
                    ]);
                }
            });
        } catch (\Throwable $e) {
            if ($newIconPath !== null) {
                Storage::disk('public')->delete($newIconPath);
            }

            throw $e;
        }

        if ($newIconPath !== null && $category->getOriginal('icon')) {
            Storage::disk('public')->delete(
                $category->getOriginal('icon')
            );
        }

        return $category;
    }

    public function deleteCategory(Category $category): void
    {
        if ($this->categoryRepository->hasEvent($category)) {
            throw new ResourceInUseException(
                'You cannot delete this category because it is already being used in an event.'
            );
        }

        $this->categoryRepository->delete($category);

        $this->logRepository->record([
            'action' => 'admin.Deleted_category',
            'context' => ['category_id', $category->id],
        ]);
    }

    private function storeIcon(UploadedFile $icon): string
    {
        $path = $icon->store('categories', 'public');

        if ($path === false) {
            throw new RuntimeException('Failed to save icon.');
        }

        return $path;
    }
}

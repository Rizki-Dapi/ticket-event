<?php

namespace App\Repositories\Catalog;

use App\Models\Category;
use App\Repositories\Interfaces\Catalog\CategoryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Override;

class CategoryRepository implements CategoryRepositoryInterface
{
    #[Override]
    public function findById(int $id): ?Category
    {
        return Category::find($id);
    }

    #[Override]
    public function findBySlug(string $slug): ?Category
    {
        return Category::where('slug', $slug)->first();
    }

    #[Override]
    public function get(): Collection
    {
        return Category::get();
    }

    #[Override]
    public function create(array $data): Category
    {
        return Category::create($data);
    }

    #[Override]
    public function update(Category $category, array $data): Category
    {
        $category->update($data);

        return $category->refresh();
    }

    #[Override]
    public function delete(Category $category): void
    {
        $category->delete();
    }

    #[Override]
    public function hasEvent(Category $category): bool
    {
        return $category->events()->exists();
    }
}

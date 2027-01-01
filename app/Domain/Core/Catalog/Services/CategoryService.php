<?php

namespace App\Domain\Core\Catalog\Services;

use App\Domain\Core\Catalog\Models\Category;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

class CategoryService
{
    public function __construct(private readonly CatalogImages $images) {}

    /** @param array<string, mixed> $data validated by CategoryRequest */
    public function create(array $data, UploadedFile $image): Category
    {
        return $this->images->saving('category', $image, null, fn (array $stored) => Category::create([...Arr::only($data, ['name', 'description']), ...$stored]));
    }

    public function update(Category $category, array $data, ?UploadedFile $image = null): void
    {
        $this->images->saving('category', $image, $category->getRawOriginal('image'), fn (array $stored) => $category->update([...Arr::only($data, ['name', 'description']), ...$stored]));
    }

    public function delete(Category $category): void
    {
        $this->images->deleting('category', $category, 'category', 'Kategori ini masih dipakai produk sehingga tidak bisa dihapus.');
    }
}

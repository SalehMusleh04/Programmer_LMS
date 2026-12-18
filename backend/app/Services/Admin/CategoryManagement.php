<?php

namespace App\Services\Admin;

use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryManagement
{
    public function save(string $name, ?int $id = null): Category
    {
        $connection = DB::connection();
        // The schema has a unique slug. Serialize admin writes to enforce uniqueness of names too.
        $lock = hash('sha256', $connection->getDatabaseName().':admin:category-names');
        $acquired = $connection->selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock], false);
        abort_unless((int) $acquired->acquired === 1, 409, 'Another category is being saved. Please retry.');

        try {
            return $connection->transaction(function () use ($name, $id) {
                $category = $id === null ? new Category : Category::lockForUpdate()->findOrFail($id);
                $others = Category::query()->when($id !== null, fn ($query) => $query->where('id', '<>', $id));

                if ((clone $others)->where('name', $name)->exists()) {
                    throw ValidationException::withMessages(['name' => 'A category with this name already exists.']);
                }

                if ($category->name !== $name) {
                    $base = rtrim(substr(Str::slug($name), 0, 230), '-') ?: 'category';
                    $slug = $base;
                    for ($suffix = 2; (clone $others)->where('slug', $slug)->exists(); $suffix++) {
                        $slug = $base.'-'.$suffix;
                    }
                    $category->fill(['name' => $name, 'slug' => $slug])->save();
                }

                return $category->loadCount('courses');
            }, 3);
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lock], false);
        }
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $category = Category::lockForUpdate()->findOrFail($id);
            abort_if($category->courses()->exists(), 409, 'Only unused categories can be deleted.');
            $category->delete();
        }, 3);
    }
}

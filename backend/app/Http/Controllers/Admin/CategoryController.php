<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Admin\CatalogStatistics;
use App\Services\Admin\CategoryManagement;
use App\Services\Admin\CsvDownload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->filters($request);

        return JsonResource::collection($this->filtered($filters)
            ->orderBy('name')->orderBy('id')->paginate($filters['per_page'] ?? 15)->appends($filters));
    }

    public function export(Request $request): StreamedResponse
    {
        return CsvDownload::stream('athar-categories.csv', ['ID', 'Name', 'Slug', 'Courses', 'Created Date (UTC)'],
            $this->filtered($this->filters($request))->lazyByIdDesc(500),
            fn (Category $category) => [
                $category->id, $category->name, $category->slug, $category->courses_count,
                $category->created_at?->toDateString(),
            ]);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'usage' => ['nullable', 'in:used,unused'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('created_from'), ['after_or_equal:created_from'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
    }

    private function filtered(array $filters): Builder
    {
        $search = trim($filters['search'] ?? '');
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
        $usage = $filters['usage'] ?? null;

        return Category::withCount('courses')
            ->when($search !== '', fn ($query) => $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]))
            ->when($usage === 'used', fn ($query) => $query->has('courses'))
            ->when($usage === 'unused', fn ($query) => $query->doesntHave('courses'))
            ->when(isset($filters['created_from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['created_from']))
            ->when(isset($filters['created_to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['created_to']));
    }

    public function statistics(CatalogStatistics $statistics): array
    {
        return ['data' => $statistics->get(Category::query(), [
            'used' => Category::has('courses')->count(),
            'unused' => Category::doesntHave('courses')->count(),
        ])];
    }

    public function options(): array
    {
        return ['data' => Category::orderBy('name')->orderBy('id')->get(['id', 'name'])];
    }

    public function show(int $id): JsonResource
    {
        return new JsonResource(Category::withCount('courses')->findOrFail($id));
    }

    public function store(Request $request, CategoryManagement $categories): JsonResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:255']])['name'];

        return (new JsonResource($categories->save($name)))->response()->setStatusCode(201);
    }

    public function update(Request $request, CategoryManagement $categories, int $id): JsonResource
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:255']])['name'];

        return new JsonResource($categories->save($name, $id));
    }

    public function destroy(CategoryManagement $categories, int $id): Response
    {
        $categories->delete($id);

        return response()->noContent();
    }
}

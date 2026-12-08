<?php

namespace App\Http\Controllers;

use App\Models\CateringCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Website catering categories (e.g. Buffet Packages, Food Trays).
 */
class CateringCategoryController extends Controller
{
    public function index(): View
    {
        return view('website.catering-categories.index');
    }

    public function data(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 10), 100));
        $search = trim((string) $request->input('search', ''));
        $sort = in_array($request->input('sort'), ['id', 'name', 'sort_order', 'created_at'], true) ? $request->input('sort') : 'sort_order';
        $direction = strtolower((string) $request->input('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        $categories = CateringCategory::withCount('packages')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json($categories);
    }

    public function create(): View
    {
        return view('website.catering-categories.form', ['category' => new CateringCategory(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        CateringCategory::create($this->validated($request));

        return redirect()->route('website.catering-categories.index')->with('success', 'Catering category created successfully.');
    }

    public function edit(CateringCategory $cateringCategory): View
    {
        return view('website.catering-categories.form', ['category' => $cateringCategory]);
    }

    public function update(Request $request, CateringCategory $cateringCategory): RedirectResponse
    {
        $cateringCategory->update($this->validated($request, $cateringCategory));

        return redirect()->route('website.catering-categories.index')->with('success', 'Catering category updated successfully.');
    }

    public function destroy(CateringCategory $cateringCategory): RedirectResponse
    {
        if ($cateringCategory->packages()->exists()) {
            return back()->withErrors(['category' => 'Move or delete the packages in this category first.']);
        }

        $cateringCategory->delete();

        return redirect()->route('website.catering-categories.index')->with('success', 'Catering category deleted successfully.');
    }

    private function validated(Request $request, ?CateringCategory $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('catering_categories', 'name')->ignore($category)],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return [
            ...$data,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}

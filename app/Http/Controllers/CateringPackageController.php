<?php

namespace App\Http\Controllers;

use App\Models\CateringCategory;
use App\Models\CateringPackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Website catering packages: pax range, price and inclusions per package.
 */
class CateringPackageController extends Controller
{
    public function index(): View
    {
        return view('website.catering-packages.index', [
            'categories' => CateringCategory::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 10), 100));
        $search = trim((string) $request->input('search', ''));
        $categoryId = (int) $request->input('category_id', 0);
        $sort = in_array($request->input('sort'), ['id', 'name', 'pax_min', 'price', 'sort_order', 'created_at'], true) ? $request->input('sort') : 'sort_order';
        $direction = strtolower((string) $request->input('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        $packages = CateringPackage::with('category')
            ->when($categoryId > 0, fn ($query) => $query->where('catering_category_id', $categoryId))
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('name', 'like', "%{$search}%")
                    ->orWhere('subtitle', 'like', "%{$search}%")
                    ->orWhere('inclusions', 'like', "%{$search}%");
            }))
            ->orderBy($sort, $direction)
            ->orderBy('name')
            ->paginate($perPage);

        $packages->getCollection()->each(fn (CateringPackage $package) => $package->setAttribute('pax_label', $package->paxLabel()));

        return response()->json($packages);
    }

    public function create(Request $request): View
    {
        return view('website.catering-packages.form', [
            'package' => new CateringPackage([
                'catering_category_id' => $request->integer('category_id') ?: null,
                'price_unit' => 'per head',
                'is_active' => true,
            ]),
            'categories' => CateringCategory::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CateringPackage::create($this->validated($request));

        return redirect()->route('website.catering-packages.index')->with('success', 'Catering package created successfully.');
    }

    public function edit(CateringPackage $cateringPackage): View
    {
        return view('website.catering-packages.form', [
            'package' => $cateringPackage,
            'categories' => CateringCategory::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, CateringPackage $cateringPackage): RedirectResponse
    {
        $cateringPackage->update($this->validated($request));

        return redirect()->route('website.catering-packages.index')->with('success', 'Catering package updated successfully.');
    }

    public function destroy(CateringPackage $cateringPackage): RedirectResponse
    {
        $cateringPackage->delete();

        return redirect()->route('website.catering-packages.index')->with('success', 'Catering package deleted successfully.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'catering_category_id' => ['required', 'integer', 'exists:catering_categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'subtitle' => ['nullable', 'string', 'max:200'],
            'pax_min' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'pax_max' => ['nullable', 'integer', 'min:1', 'max:10000', 'gte:pax_min'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'price_unit' => ['required', 'string', Rule::in(CateringPackage::PRICE_UNITS)],
            'inclusions' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        return [
            ...$data,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_featured' => $request->boolean('is_featured'),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}

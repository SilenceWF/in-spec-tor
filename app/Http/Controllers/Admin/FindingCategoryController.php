<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FindingCategory;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin → Είδη ευρημάτων: the categories a finding can have. Renamed or switched off, never deleted. */
class FindingCategoryController extends Controller
{
    public function index()
    {
        return view('admin.finding-categories', ['categories' => FindingCategory::ordered()->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $category = FindingCategory::create($data + ['sort_order' => (int) FindingCategory::max('sort_order') + 1]);
        Audit::log('finding_category.created', null, ['name' => $category->name]);

        return back()->with('status', __('ui.saved'));
    }

    public function update(Request $request, FindingCategory $category)
    {
        $before = $category->only('name', 'is_active');
        $category->update($this->validated($request, $category) + ['is_active' => $request->boolean('is_active')]);
        Audit::log('finding_category.updated', null, ['from' => $before, 'to' => $category->only('name', 'is_active')]);

        return back()->with('status', __('ui.saved'));
    }

    private function validated(Request $request, ?FindingCategory $category = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        return $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('finding_categories', 'name')->ignore($category?->id)]]);
    }
}

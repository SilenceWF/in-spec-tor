<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin → Εγκαταστάσεις: the sites an inspection can be made at, and the code each has in document numbers. */
class SiteController extends Controller
{
    public function index()
    {
        return view('admin.sites', ['sites' => Site::ordered()->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['sort_order'] = (int) Site::max('sort_order') + 1;
        $site = Site::create($data);
        Audit::log('site.created', null, ['code' => $site->code, 'name' => $site->name]);

        return back()->with('status', __('ui.saved'));
    }

    public function update(Request $request, Site $site)
    {
        $before = $site->only('code', 'name', 'is_active');
        $site->update($this->validated($request, $site) + ['is_active' => $request->boolean('is_active')]);
        Audit::log('site.updated', null, ['from' => $before, 'to' => $site->only('code', 'name', 'is_active')]);

        return back()->with('status', __('ui.saved'));
    }

    private function validated(Request $request, ?Site $site = null): array
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $v = $request->validate([
            'code' => ['required', 'regex:'.Site::CODE_PATTERN, Rule::unique('sites', 'code')->ignore($site?->id)],
            'name' => 'required|string|max:80',
        ]);

        return ['code' => $v['code'], 'name' => trim($v['name'])];
    }
}

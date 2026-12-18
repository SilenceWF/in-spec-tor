<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FieldSuggestion;
use App\Services\Audit;

/** Admin → Dropdown lists: the values people added by typing them. Remove a typo here. */
class SuggestionController extends Controller
{
    public function index()
    {
        return view('admin.suggestions', ['rows' => FieldSuggestion::with('createdBy')->orderBy('list')->orderBy('value')->get()->groupBy('list')]);
    }

    public function destroy(FieldSuggestion $suggestion)
    {
        Audit::log('suggestion.removed', null, ['list' => $suggestion->list, 'value' => $suggestion->value]);
        $suggestion->delete();

        return back()->with('status', __('admin.suggestions.removed'));
    }
}

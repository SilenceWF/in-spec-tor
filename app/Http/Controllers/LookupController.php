<?php

namespace App\Http\Controllers;

use App\Models\FieldSuggestion;
use App\Models\Form;
use App\Models\Submission;
use App\Services\Audit;
use App\Services\ErpLookup;
use App\Services\Submissions;
use Illuminate\Http\Request;

/**
 * The options of a "suggest" field (carriers, vehicles…): the ERP's list plus the values people added by
 * typing them. The answer on the form is always plain text; this only feeds the dropdown.
 */
class LookupController extends Controller
{
    public function __construct(private ErpLookup $erp) {}

    public function index(Request $request, string $list)
    {
        $this->authorize('create', Submission::class);
        $field = $this->field($list);
        $q = Submissions::fold((string) $request->query('q'));

        $erp = $this->erp->list($list);
        $seen = array_flip(array_map([ErpLookup::class, 'normalise'], $erp));
        $items = $erp;
        foreach (FieldSuggestion::where('list', $list)->orderBy('value')->pluck('value') as $v) {
            if (! isset($seen[ErpLookup::normalise($v)])) {
                $items[] = $v;
            }
        }
        if ($q !== '') {
            $items = array_values(array_filter($items, fn ($v) => str_contains(Submissions::fold($v), $q)));
        }

        return response()->json(['items' => array_slice($items, 0, 400), 'can_add' => (bool) $field['suggest_new'], 'from_erp' => $this->erp->hasList($list)]);
    }

    public function store(Request $request, string $list)
    {
        $this->authorize('create', Submission::class);
        abort_unless($this->field($list)['suggest_new'], 403);
        $data = $request->validate(['value' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\p{N}][\p{L}\p{N} .\/-]*$/u']]);
        $value = trim((string) preg_replace('/\s+/u', ' ', $data['value']));
        $norm = ErpLookup::normalise($value);

        // Already there (in the ERP or added before): answer with the spelling that exists.
        foreach ($this->erp->list($list) as $v) {
            if (ErpLookup::normalise($v) === $norm) {
                return response()->json(['value' => $v, 'added' => false]);
            }
        }
        $row = FieldSuggestion::firstOrCreate(['list' => $list, 'normalised' => $norm], ['value' => $value, 'created_by_id' => $request->user()->id]);
        if ($row->wasRecentlyCreated) {
            Audit::log('suggestion.added', null, ['list' => $list, 'value' => $value]);
        }

        return response()->json(['value' => $row->value, 'added' => $row->wasRecentlyCreated]);
    }

    /** The suggest field of an active form that uses this list (404 for any other name). */
    private function field(string $list): array
    {
        abort_unless(preg_match('/^[a-z][a-z0-9_]{0,30}$/', $list), 404);
        foreach (Form::active()->get() as $form) {
            foreach ($form->definition()->fields() as $f) {
                if (($f['suggest'] ?? null) === $list) {
                    return $f;
                }
            }
        }
        abort(404);
    }
}

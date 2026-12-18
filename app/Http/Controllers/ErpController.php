<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Models\Submission;
use App\Services\Audit;
use App\Services\ErpLookup;
use Illuminate\Http\Request;
use RuntimeException;

/** Fills in a form from the ERP once a document number is typed. Read-only; failures never block the form. */
class ErpController extends Controller
{
    public function __construct(private ErpLookup $erp) {}

    public function document(Request $request)
    {
        $this->authorize('create', Submission::class);
        $data = $request->validate(['number' => ['required', 'string', 'regex:'.ErpLookup::NUMBER], 'form' => 'required|string|max:40']);
        $form = Form::where('key', $data['form'])->firstOrFail();

        if (! $this->erp->enabled()) {
            return response()->json(['enabled' => false]);
        }
        try {
            $result = $this->erp->find($data['number'], $form->definition());
        } catch (RuntimeException $e) {
            Audit::log('erp.lookup_failed', null, ['document' => $data['number']]);

            return response()->json(['enabled' => true, 'error' => true]);
        }
        Audit::log('erp.lookup', null, ['document' => $data['number'], 'found' => $result['found'], 'fields' => array_keys($result['fields'])]);

        return response()->json(['enabled' => true, 'found' => $result['found'], 'fields' => (object) $result['fields']]);
    }
}

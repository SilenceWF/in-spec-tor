<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\UserSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** The signed-in person's own settings: today, their saved signature. */
class ProfileController extends Controller
{
    public function __construct(private UserSignature $signatures) {}

    public function show(Request $request)
    {
        return view('profile.show', ['saved' => $this->signatures->has($request->user()), 'savedAt' => $request->user()->signature_saved_at]);
    }

    /** The saved signature as an image: only ever to its owner. */
    public function image(Request $request)
    {
        $user = $request->user();
        abort_unless($this->signatures->has($user), 404);

        return response(Storage::disk('local')->get($user->signature_path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request)
    {
        $request->validate(['drawn' => 'nullable|string', 'upload' => 'nullable|file|max:4096']);
        if ($request->hasFile('upload')) {
            $this->signatures->storeUpload($request->user(), $request->file('upload'));
        } elseif (filled($request->input('drawn'))) {
            $this->signatures->storeDrawn($request->user(), (string) $request->input('drawn'));
        } else {
            return back()->withErrors(['signature' => __('ui.profile.signature_missing')]);
        }
        Audit::log('profile.signature_saved', $request->user(), ['via' => $request->hasFile('upload') ? 'upload' : 'drawn']);

        return redirect()->route('profile')->with('status', __('ui.profile.signature_saved'));
    }

    public function destroy(Request $request)
    {
        $this->signatures->forget($request->user());
        Audit::log('profile.signature_removed', $request->user());

        return redirect()->route('profile')->with('status', __('ui.profile.signature_removed'));
    }
}

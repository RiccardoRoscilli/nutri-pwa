<?php

namespace App\Http\Controllers\Pro;

use App\Domain\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Support\Studio;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Dati dello studio usati nei documenti da firmare (informativa privacy). */
class StudioController extends Controller
{
    public function edit(Request $request)
    {
        return Inertia::render('Pro/Studio', ['studio' => Studio::for($request->user()), 'ownerName' => $request->user()->name]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'titolare' => 'required|string|max:150',
            'albo' => 'nullable|string|max:200',
            'citta' => 'required|string|max:100',
            'via' => 'required|string|max:150',
            'civico' => 'nullable|string|max:10',
            'finalita' => 'required|string|max:200',
            'tessera_sanitaria' => 'boolean',
            'consenso_approvato' => 'boolean',
        ], [
            'titolare.required' => 'Indica il titolare del trattamento.',
            'citta.required' => 'Indica la città dello studio.',
            'via.required' => 'Indica la via dello studio.',
            'finalita.required' => 'Indica la finalità del trattamento.',
        ]);
        $user = $request->user();
        $user->forceFill(['studio' => array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data)])->save();
        Audit::log('studio.updated', $user);

        return back()->with('success', 'Dati dello studio salvati.');
    }
}

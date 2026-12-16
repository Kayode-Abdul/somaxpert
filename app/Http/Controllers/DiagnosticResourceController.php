<?php

namespace App\Http\Controllers;

use App\Models\DiagnosticResource;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DiagnosticResourceController extends Controller
{
    public function index()
    {
        $this->authorize('lab.settings');

        return Inertia::render('DiagnosticResources/Index', [
            'resources' => DiagnosticResource::query()
                ->orderBy('resource_type')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('lab.settings');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'resource_type' => 'required|in:room,machine,device',
            'modality' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $validated['lab_id'] = auth()->user()->lab_id;
        $validated['is_active'] = $request->boolean('is_active', true);

        DiagnosticResource::create($validated);

        return redirect()->route('diagnostic-resources.index')
            ->with('success', 'Resource created.');
    }

    public function update(Request $request, DiagnosticResource $diagnosticResource)
    {
        $this->authorize('lab.settings');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'resource_type' => 'required|in:room,machine,device',
            'modality' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $diagnosticResource->update($validated);

        return redirect()->route('diagnostic-resources.index')
            ->with('success', 'Resource updated.');
    }

    public function destroy(DiagnosticResource $diagnosticResource)
    {
        $this->authorize('lab.settings');
        $diagnosticResource->delete();

        return redirect()->route('diagnostic-resources.index')
            ->with('success', 'Resource removed.');
    }
}

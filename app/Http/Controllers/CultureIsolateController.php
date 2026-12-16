<?php

namespace App\Http\Controllers;

use App\Models\CultureIsolate;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CultureIsolateController extends Controller
{
    public function index()
    {
        $this->authorize('catalog.manage');
        $cultureIsolates = CultureIsolate::latest()->paginate(15);
        return Inertia::render('CultureIsolates/Index', [
            'cultureIsolates' => $cultureIsolates
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('catalog.manage');
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parasite_name' => 'nullable|string|max:255',
        ]);

        $validated['lab_id'] = auth()->user()->lab_id;

        CultureIsolate::create($validated);

        return redirect()->back()->with('success', 'Culture Isolate added successfully.');
    }

    public function update(Request $request, CultureIsolate $cultureIsolate)
    {
        $this->authorize('catalog.manage');
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'parasite_name' => 'nullable|string|max:255',
        ]);

        $cultureIsolate->update($validated);

        return redirect()->back()->with('success', 'Culture Isolate updated successfully.');
    }

    public function destroy(CultureIsolate $cultureIsolate)
    {
        $this->authorize('catalog.manage');
        $cultureIsolate->delete();

        return redirect()->back()->with('success', 'Culture Isolate deleted successfully.');
    }
}

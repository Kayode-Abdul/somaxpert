<?php

namespace App\Http\Controllers;

use App\Models\Specimen;
use App\Models\TestOrder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Requests\StoreSpecimenRequest;
use Illuminate\Support\Facades\Auth;

class SpecimenController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('samples.collect');
        $labId = auth()->user()->lab_id;
        $query = Specimen::whereHas('testOrder', function($q) use ($labId) {
            $q->where('lab_id', $labId);
        })->with(['testOrder.patient', 'testOrder.test', 'collector']);

        if ($request->filled('search')) {
            $search = $request->search;
            $searchTerms = preg_split('/\s+/', trim($search));
            $query->where(function ($outer) use ($search, $searchTerms) {
                $outer->where('sample_id', 'like', "%{$search}%")
                    ->orWhereHas('testOrder.patient', function ($q) use ($search, $searchTerms) {
                        $q->where(function ($inner) use ($search, $searchTerms) {
                            foreach ($searchTerms as $term) {
                                $inner->where(function ($wordQuery) use ($term) {
                                    $wordQuery->where('first_name', 'like', "%{$term}%")
                                        ->orWhere('last_name', 'like', "%{$term}%");
                                });
                            }
                        });
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $samples = $query->latest()->paginate(15)->withQueryString();

        return Inertia::render('Samples/Index', [
            'samples' => $samples,
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function store(StoreSpecimenRequest $request)
    {
        $this->authorize('samples.collect');
        $validated = $request->validated();

        // Generate Unique Sample ID: SMP-YYYYMMDD-XXXX or PREFIX-YYYYMMDD-XXXX
        $sample_created = false;
        $specimen = null;
        $lab = auth()->user()->lab;
        $samplePrefix = $lab->sample_prefix ? trim($lab->sample_prefix) . '-' : 'SMP-';
        $samplePattern = $samplePrefix . now()->format('Ymd') . '-%';

        while (!$sample_created) {
            $latestSpecimen = \App\Models\Specimen::withoutGlobalScopes()
                ->where('sample_id', 'like', $samplePattern)
                ->orderByDesc('sample_id')
                ->first();
            
            $count = 1;
            if ($latestSpecimen) {
                $parts = explode('-', $latestSpecimen->sample_id);
                $count = intval(end($parts)) + 1;
            }
            $sampleId = $samplePrefix . now()->format('Ymd') . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);

            try {
                $specimen = Specimen::create([
                    ...$validated,
                    'sample_id' => $sampleId,
                    'collected_by' => Auth::id(),
                    'status' => 'collected',
                ]);
                $sample_created = true;
            } catch (\Illuminate\Database\QueryException $e) {
                if ($e->errorInfo[1] == 1062) {
                    // duplicate entry, retry
                    continue;
                }
                throw $e;
            }
        }

        // Update Test Order Status to 'collected'
        $specimen->testOrder->update(['status' => 'collected']);

        return redirect()->back()->with('success', 'Sample collected successfully: ' . $sampleId);
    }

    public function update(Request $request, Specimen $specimen)
    {
        $this->authorize('samples.collect');
        $validated = $request->validate([
            'status' => 'required|string|in:collected,processing,analyzed,stored,discarded',
            'storage_location' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $specimen->update($validated);

        return redirect()->back()->with('success', 'Sample updated successfully.');
    }

    public function destroy(Specimen $specimen)
    {
        $this->authorize('samples.collect');
        $specimen->delete();
        return redirect()->back()->with('success', 'Sample record deleted.');
    }
}

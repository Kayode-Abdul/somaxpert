<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLabPackageRequest;
use App\Http\Requests\UpdateLabPackageRequest;
use App\Models\LabPackage;
use App\Models\LabPackageItem;
use App\Models\Test;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LabPackageController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('catalog.manage');

        $query = LabPackage::query()->with(['items.test:id,test_name,test_code,price_walk_in,has_subtests']);

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $packages = $query->latest()->get()->map(function (LabPackage $package) {
            $listSum = $package->items->sum(fn ($item) => (float) ($item->test?->price_walk_in ?? 0));

            return [
                'id' => $package->id,
                'code' => $package->code,
                'name' => $package->name,
                'description' => $package->description,
                'price_walk_in' => $package->price_walk_in,
                'price_hmo' => $package->price_hmo,
                'price_doctor_referred' => $package->price_doctor_referred,
                'is_active' => $package->is_active,
                'test_ids' => $package->items->pluck('test_id')->values(),
                'tests' => $package->items->map(fn ($item) => [
                    'id' => $item->test?->id,
                    'test_name' => $item->test?->test_name,
                    'test_code' => $item->test?->test_code,
                    'price_walk_in' => $item->test?->price_walk_in,
                    'has_subtests' => (bool) ($item->test?->has_subtests),
                ])->filter(fn ($t) => $t['id'])->values(),
                'list_price_sum' => round($listSum, 2),
                'savings' => round(max(0, $listSum - (float) $package->price_walk_in), 2),
            ];
        });

        return Inertia::render('LabPackages/Index', [
            'packages' => $packages,
            'tests' => Test::where('is_active', true)
                ->where('is_group', false)
                ->orderBy('test_name')
                ->get(['id', 'test_name', 'test_code', 'price_walk_in', 'has_subtests']),
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(StoreLabPackageRequest $request)
    {
        $this->authorize('catalog.manage');
        $validated = $request->validated();
        $labId = auth()->user()->lab_id;

        DB::transaction(function () use ($validated, $labId) {
            $package = LabPackage::create([
                'lab_id' => $labId,
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'price_walk_in' => $validated['price_walk_in'],
                'price_hmo' => $validated['price_hmo'] ?? $validated['price_walk_in'],
                'price_doctor_referred' => $validated['price_doctor_referred'] ?? $validated['price_walk_in'],
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->syncItems($package, $validated['test_ids'], $labId);
        });

        return redirect()->route('lab-packages.index')
            ->with('success', 'Package created successfully.');
    }

    public function update(UpdateLabPackageRequest $request, LabPackage $labPackage)
    {
        $this->authorize('catalog.manage');
        $validated = $request->validated();
        $labId = auth()->user()->lab_id;

        DB::transaction(function () use ($labPackage, $validated, $labId) {
            $labPackage->update([
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'price_walk_in' => $validated['price_walk_in'],
                'price_hmo' => $validated['price_hmo'] ?? $validated['price_walk_in'],
                'price_doctor_referred' => $validated['price_doctor_referred'] ?? $validated['price_walk_in'],
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->syncItems($labPackage, $validated['test_ids'], $labId);
        });

        return redirect()->route('lab-packages.index')
            ->with('success', 'Package updated successfully.');
    }

    public function destroy(LabPackage $labPackage)
    {
        $this->authorize('catalog.manage');

        DB::transaction(function () use ($labPackage) {
            $labPackage->items()->delete();
            $labPackage->delete();
        });

        return redirect()->route('lab-packages.index')
            ->with('success', 'Package deleted successfully.');
    }

    /**
     * @param  array<int>  $testIds
     */
    protected function syncItems(LabPackage $package, array $testIds, int $labId): void
    {
        $testIds = array_values(array_unique(array_map('intval', $testIds)));
        $existing = $package->items()->withTrashed()->get()->keyBy('test_id');
        $keep = [];

        foreach ($testIds as $index => $testId) {
            $keep[] = $testId;
            if ($existing->has($testId)) {
                $item = $existing->get($testId);
                if ($item->trashed()) {
                    $item->restore();
                }
                $item->update([
                    'sort_order' => $index,
                    'is_synced' => false,
                ]);
            } else {
                LabPackageItem::create([
                    'lab_id' => $labId,
                    'lab_package_id' => $package->id,
                    'test_id' => $testId,
                    'sort_order' => $index,
                ]);
            }
        }

        $package->items()
            ->whereNotIn('test_id', $keep)
            ->get()
            ->each
            ->delete();
    }
}

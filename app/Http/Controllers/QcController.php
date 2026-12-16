<?php

namespace App\Http\Controllers;

use App\Models\Instrument;
use App\Models\QcLot;
use App\Models\QcMaterial;
use App\Models\QcResult;
use App\Models\QcRun;
use App\Models\Test;
use App\Services\WestgardRulesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class QcController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeQcView();

        $runs = QcRun::with(['instrument', 'performer', 'results.lot.material.test'])
            ->latest('run_at')
            ->paginate(15)
            ->withQueryString();

        $instruments = Instrument::query()->orderBy('name')->get();
        $materials = QcMaterial::with(['test', 'lots' => fn ($q) => $q->where('is_active', true)->latest()])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $lots = QcLot::with('material.test')
            ->where('is_active', true)
            ->latest()
            ->limit(100)
            ->get();
        $tests = Test::query()
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->orderBy('test_name')
            ->get(['id', 'test_name', 'test_code', 'department']);

        $chartLotId = $request->integer('chart_lot_id') ?: ($lots->first()?->id);
        $chartPoints = [];
        $chartLot = null;
        if ($chartLotId) {
            $chartLot = QcLot::with('material.test')->find($chartLotId);
            $chartPoints = QcResult::query()
                ->where('qc_lot_id', $chartLotId)
                ->with('run')
                ->orderBy('id')
                ->limit(60)
                ->get()
                ->map(fn (QcResult $r) => [
                    'id' => $r->id,
                    'value' => (float) $r->measured_value,
                    'z' => $r->z_score !== null ? (float) $r->z_score : null,
                    'status' => $r->rule_status,
                    'flags' => $r->flags ?? [],
                    'run_at' => optional($r->run?->run_at)->toDateTimeString(),
                ]);
        }

        $failedToday = QcResult::query()
            ->where('rule_status', 'fail')
            ->whereHas('run', fn ($q) => $q->whereDate('run_at', today()))
            ->count();

        return Inertia::render('Qc/Index', [
            'runs' => $runs,
            'instruments' => $instruments,
            'materials' => $materials,
            'lots' => $lots,
            'tests' => $tests,
            'chartLotId' => $chartLotId,
            'chartLot' => $chartLot,
            'chartPoints' => $chartPoints,
            'failedToday' => $failedToday,
            'qcBlockVerifyOnFail' => (bool) (auth()->user()?->lab?->qc_block_verify_on_fail),
        ]);
    }

    public function storeInstrument(Request $request)
    {
        $this->authorizeQcManage();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'is_active' => 'nullable|boolean',
        ]);

        Instrument::create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return redirect()->route('qc.index')->with('success', 'Instrument saved.');
    }

    public function storeMaterial(Request $request)
    {
        $this->authorizeQcManage();
        $data = $request->validate([
            'test_id' => 'required|exists:tests,id',
            'name' => 'required|string|max:255',
            'level' => 'required|in:L1,L2,L3',
            'analyte_name' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        QcMaterial::create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return redirect()->route('qc.index')->with('success', 'QC material saved.');
    }

    public function storeLot(Request $request)
    {
        $this->authorizeQcManage();
        $data = $request->validate([
            'qc_material_id' => 'required|exists:qc_materials,id',
            'lot_number' => 'required|string|max:100',
            'expires_at' => 'nullable|date',
            'mean' => 'nullable|numeric',
            'sd' => 'nullable|numeric|min:0',
            'min_value' => 'nullable|numeric',
            'max_value' => 'nullable|numeric',
            'is_active' => 'nullable|boolean',
        ]);

        foreach (['mean', 'sd', 'min_value', 'max_value'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === '') {
                $data[$field] = null;
            }
        }

        QcLot::create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return redirect()->route('qc.index')->with('success', 'QC lot saved.');
    }

    public function storeRun(Request $request, WestgardRulesService $westgard)
    {
        $this->authorizeQcEnter();

        $data = $request->validate([
            'instrument_id' => 'nullable|exists:instruments,id',
            'run_at' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'results' => 'required|array|min:1',
            'results.*.qc_lot_id' => 'required|exists:qc_lots,id',
            'results.*.measured_value' => 'required|numeric',
            'results.*.comment' => 'nullable|string|max:500',
        ]);

        $run = DB::transaction(function () use ($data, $westgard) {
            $statuses = [];
            $summaryFlags = [];

            $run = QcRun::create([
                'instrument_id' => $data['instrument_id'] ?? null,
                'run_at' => $data['run_at'] ?? now(),
                'performed_by' => auth()->id(),
                'status' => 'accepted',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['results'] as $row) {
                $lot = QcLot::with('material')->findOrFail($row['qc_lot_id']);
                $prev = $westgard->previousResultForLot($lot->id);
                $eval = $westgard->evaluate((float) $row['measured_value'], $lot, $prev);
                $statuses[] = $eval['rule_status'];
                $summaryFlags = array_merge($summaryFlags, $eval['flags']);

                QcResult::create([
                    'qc_run_id' => $run->id,
                    'qc_lot_id' => $lot->id,
                    'measured_value' => $row['measured_value'],
                    'z_score' => $eval['z_score'],
                    'flags' => $eval['flags'],
                    'rule_status' => $eval['rule_status'],
                    'comment' => $row['comment'] ?? null,
                ]);
            }

            $run->update([
                'status' => $westgard->rollupStatus($statuses),
                'westgard_summary' => [
                    'flags' => array_values(array_unique($summaryFlags)),
                    'points' => count($statuses),
                    'failed' => count(array_filter($statuses, fn ($s) => $s === 'fail')),
                    'warned' => count(array_filter($statuses, fn ($s) => $s === 'warn')),
                ],
            ]);

            return $run->fresh();
        });

        $msg = match ($run->status) {
            'rejected' => 'QC run recorded — REJECTED by Westgard rules.',
            'warning' => 'QC run recorded — warning (1-2s). Review before verifying patients.',
            default => 'QC run accepted.',
        };

        return redirect()->route('qc.index', ['chart_lot_id' => $data['results'][0]['qc_lot_id'] ?? null])
            ->with($run->status === 'rejected' ? 'error' : 'success', $msg);
    }

    protected function authorizeQcView(): void
    {
        $user = auth()->user();
        if (!$user || !(
            $user->hasPermission('qc.enter')
            || $user->hasPermission('qc.manage')
            || $user->hasPermission('results.verify')
            || $user->hasPermission('results.enter')
        )) {
            abort(403);
        }
    }

    protected function authorizeQcEnter(): void
    {
        $user = auth()->user();
        if (!$user || !(
            $user->hasPermission('qc.enter')
            || $user->hasPermission('qc.manage')
        )) {
            abort(403);
        }
    }

    protected function authorizeQcManage(): void
    {
        $user = auth()->user();
        if (!$user || !(
            $user->hasPermission('qc.manage')
        )) {
            abort(403);
        }
    }
}

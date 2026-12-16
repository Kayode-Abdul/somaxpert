<?php

namespace App\Http\Controllers;

use App\Models\DiagnosticResource;
use App\Models\DiagnosticStudy;
use App\Models\Lab;
use App\Traits\HandlesImages;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class DiagnosticStudyController extends Controller
{
    use HandlesImages;

    public function index(Request $request)
    {
        $this->authorizeStudy('studies.view', ['orders.view', 'results.enter']);

        $query = DiagnosticStudy::with([
            'patient:id,first_name,last_name,patient_id',
            'testOrder.test:id,test_name,test_code,department',
        ])->latest('id');

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('service_type') && $request->service_type !== 'all') {
            $query->where('service_type', $request->service_type);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('accession_number', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($pq) use ($search) {
                        $pq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_id', 'like', "%{$search}%");
                    });
            });
        }

        return Inertia::render('DiagnosticStudies/Index', [
            'studies' => $query->paginate(20)->withQueryString(),
            'filters' => $request->only(['search', 'status', 'service_type']),
            'counts' => $this->queueCounts(),
        ]);
    }

    /**
     * Technologist acquisition queue + reporting queue.
     */
    public function worklist(Request $request)
    {
        $this->authorizeStudy('studies.worklist', ['orders.view', 'results.enter', 'studies.view']);

        $queue = $request->get('queue', 'acquisition'); // acquisition | reporting

        $base = DiagnosticStudy::with([
            'patient:id,first_name,last_name,patient_id',
            'testOrder.test:id,test_name,test_code,department',
            'resource:id,name,resource_type,modality',
        ]);

        if ($queue === 'reporting') {
            $studies = (clone $base)
                ->whereIn('status', ['acquired', 'reporting', 'preliminary'])
                ->orderByRaw("CASE priority WHEN 'stat' THEN 1 WHEN 'urgent' THEN 2 ELSE 3 END")
                ->orderBy('acquired_at')
                ->paginate(30)
                ->withQueryString();
        } else {
            $studies = (clone $base)
                ->whereIn('status', ['scheduled', 'arrived'])
                ->orderByRaw("CASE priority WHEN 'stat' THEN 1 WHEN 'urgent' THEN 2 ELSE 3 END")
                ->orderBy('ordered_at')
                ->paginate(30)
                ->withQueryString();
        }

        return Inertia::render('DiagnosticStudies/Worklist', [
            'studies' => $studies,
            'queue' => $queue,
            'counts' => $this->queueCounts(),
        ]);
    }

    public function show(DiagnosticStudy $diagnosticStudy)
    {
        $this->authorizeStudy('studies.view', ['orders.view', 'results.enter']);

        $diagnosticStudy->load([
            'patient',
            'testOrder.test',
            'testOrder.lab',
            'appointment',
            'resource',
            'files',
            'reportedBy:id,first_name,last_name',
            'finalizedBy:id,first_name,last_name',
        ]);

        // Expose share URL only when valid (token stays hidden on model).
        $shareUrl = null;
        if ($diagnosticStudy->hasValidShareLink()) {
            $shareUrl = route('diagnostic-studies.shared', $diagnosticStudy->share_token);
        }

        return Inertia::render('DiagnosticStudies/Show', [
            'study' => $diagnosticStudy,
            'resources' => DiagnosticResource::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'resource_type', 'modality']),
            'shareUrl' => $shareUrl,
            'flashShareUrl' => session('share_url'),
            'canAcquire' => $this->userCan('studies.acquire', ['results.enter', 'samples.collect']),
            'canReport' => $this->userCan('studies.report', ['results.enter', 'results.edit']),
            'canFinalize' => $this->userCan('studies.finalize', ['results.verify']),
            'canPrint' => $this->userCan('results.print', ['orders.view', 'studies.view']),
        ]);
    }

    public function update(Request $request, DiagnosticStudy $diagnosticStudy)
    {
        $this->authorizeStudy('studies.report', ['results.enter', 'results.edit']);

        if ($diagnosticStudy->status === 'final') {
            $this->authorizeStudy('results.amend', ['studies.finalize']);
        }

        $validated = $request->validate([
            'body_part' => 'nullable|string|max:255',
            'priority' => 'nullable|in:routine,urgent,stat',
            'status' => 'required|in:scheduled,arrived,acquired,reporting,preliminary,final,cancelled',
            'technique' => 'nullable|string',
            'findings' => 'nullable|string',
            'impression' => 'nullable|string',
            'clinical_history' => 'nullable|string',
            'contrast_used' => 'nullable|boolean',
            'contrast_agent' => 'nullable|string|max:255',
            'contrast_volume_ml' => 'nullable|numeric|min:0',
            'radiation_dose_mgy' => 'nullable|numeric|min:0',
            'resource_id' => 'nullable|exists:diagnostic_resources,id',
        ]);

        $validated['contrast_used'] = $request->boolean('contrast_used');

        $this->applyStatusSideEffects($diagnosticStudy, $validated);

        $diagnosticStudy->update($validated);

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'Study updated successfully.');
    }

    public function acquire(DiagnosticStudy $diagnosticStudy)
    {
        $this->authorizeStudy('studies.acquire', ['results.enter', 'samples.collect']);

        if (!in_array($diagnosticStudy->status, ['scheduled', 'arrived'], true)) {
            return redirect()->back()->with('error', 'Only scheduled/arrived studies can be marked acquired.');
        }

        $diagnosticStudy->update([
            'status' => 'acquired',
            'acquired_at' => now(),
        ]);

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'Study marked as acquired.');
    }

    public function startReporting(DiagnosticStudy $diagnosticStudy)
    {
        $this->authorizeStudy('studies.report', ['results.enter', 'results.edit']);

        if (!in_array($diagnosticStudy->status, ['acquired', 'reporting', 'preliminary'], true)) {
            return redirect()->back()->with('error', 'Acquire the study before reporting.');
        }

        $diagnosticStudy->update([
            'status' => 'reporting',
            'reported_at' => $diagnosticStudy->reported_at ?: now(),
            'reported_by' => $diagnosticStudy->reported_by ?: auth()->id(),
        ]);

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'Study moved to reporting.');
    }

    public function finalize(DiagnosticStudy $diagnosticStudy)
    {
        $this->authorizeStudy('studies.finalize', ['results.verify']);

        if (!in_array($diagnosticStudy->status, ['reporting', 'preliminary', 'acquired'], true)) {
            return redirect()->back()->with('error', 'Study cannot be finalized from its current status.');
        }

        if (blank($diagnosticStudy->findings) && blank($diagnosticStudy->impression)) {
            return redirect()->back()->with('error', 'Add findings or impression before finalizing.');
        }

        $diagnosticStudy->update([
            'status' => 'final',
            'reported_at' => $diagnosticStudy->reported_at ?: now(),
            'reported_by' => $diagnosticStudy->reported_by ?: auth()->id(),
            'finalized_at' => now(),
            'finalized_by' => auth()->id(),
        ]);

        $diagnosticStudy->testOrder?->update(['status' => 'completed']);

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'Study finalized.');
    }

    public function print(DiagnosticStudy $diagnosticStudy)
    {
        $this->authorizeStudy('results.print', ['orders.view', 'studies.view']);

        $diagnosticStudy->load([
            'patient',
            'testOrder.test',
            'reportedBy',
            'finalizedBy',
        ]);

        $lab = $this->prepareLabForReport($diagnosticStudy);
        $view = $diagnosticStudy->service_type === 'ecg' ? 'reports.ecg_report' : 'reports.imaging_report';

        return view($view, [
            'study' => $diagnosticStudy,
            'lab' => $lab,
            'is_pdf' => false,
        ]);
    }

    public function pdf(DiagnosticStudy $diagnosticStudy)
    {
        $this->authorizeStudy('results.print', ['results.download', 'orders.view', 'studies.view']);

        $diagnosticStudy->load([
            'patient',
            'testOrder.test',
            'reportedBy',
            'finalizedBy',
        ]);

        $lab = $this->prepareLabForReport($diagnosticStudy);
        $view = $diagnosticStudy->service_type === 'ecg' ? 'reports.ecg_report' : 'reports.imaging_report';

        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])
            ->loadView($view, [
                'study' => $diagnosticStudy,
                'lab' => $lab,
                'is_pdf' => true,
            ]);

        $patientName = Str::slug(
            trim(($diagnosticStudy->patient->first_name ?? '') . ' ' . ($diagnosticStudy->patient->last_name ?? '')),
            '_'
        ) ?: 'patient';

        $prefix = $diagnosticStudy->service_type === 'ecg' ? 'ECG_Report' : 'Imaging_Report';

        return $pdf->download("{$prefix}_{$patientName}_{$diagnosticStudy->accession_number}.pdf");
    }

    protected function applyStatusSideEffects(DiagnosticStudy $study, array &$validated): void
    {
        if ($validated['status'] === 'acquired' && !$study->acquired_at) {
            $validated['acquired_at'] = now();
        }

        if (in_array($validated['status'], ['reporting', 'preliminary', 'final'], true)) {
            $validated['reported_at'] = $study->reported_at ?: now();
            $validated['reported_by'] = $study->reported_by ?: auth()->id();
        }

        if ($validated['status'] === 'final') {
            $validated['finalized_at'] = now();
            $validated['finalized_by'] = auth()->id();
            $study->testOrder?->update(['status' => 'completed']);
        }
    }

    protected function prepareLabForReport(DiagnosticStudy $study): Lab
    {
        $lab = $study->testOrder?->lab ?: Lab::find(auth()->user()->lab_id);
        if (!$lab) {
            $lab = new Lab(['name' => config('app.name', 'Diagnostic Centre')]);
        }

        $lab->header_base64 = $this->imageToBase64($lab->header_image_path ?? null);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path ?? null);

        return $lab;
    }

    protected function queueCounts(): array
    {
        return [
            'acquisition' => DiagnosticStudy::whereIn('status', ['scheduled', 'arrived'])->count(),
            'reporting' => DiagnosticStudy::whereIn('status', ['acquired', 'reporting', 'preliminary'])->count(),
            'final' => DiagnosticStudy::where('status', 'final')->count(),
        ];
    }

    protected function authorizeStudy(string $permission, array $fallbacks = []): void
    {
        if ($this->userCan($permission, $fallbacks)) {
            return;
        }

        abort(403, 'Unauthorized.');
    }

    protected function userCan(string $permission, array $fallbacks = []): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        if ($user->hasPermission($permission)) {
            return true;
        }

        foreach ($fallbacks as $fallback) {
            if ($user->hasPermission($fallback)) {
                return true;
            }
        }

        return false;
    }
}

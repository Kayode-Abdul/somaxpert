<?php

namespace App\Http\Controllers;

use App\Models\DiagnosticStudy;
use App\Models\Lab;
use App\Traits\HandlesImages;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DiagnosticStudyShareController extends Controller
{
    use HandlesImages;

    /**
     * Staff: create/refresh a time-limited referrer share link.
     */
    public function create(Request $request, DiagnosticStudy $diagnosticStudy)
    {
        $user = auth()->user();
        if (
            !$user->hasPermission('studies.finalize')
            && !$user->hasPermission('results.print')
            && !$user->hasPermission('orders.view')
        ) {
            abort(403);
        }

        $days = (int) $request->input('days', 7);
        $days = max(1, min($days, 30));

        $diagnosticStudy->update([
            'share_token' => Str::random(48),
            'share_expires_at' => now()->addDays($days),
        ]);

        $url = route('diagnostic-studies.shared', $diagnosticStudy->fresh()->share_token);

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'Share link created.')
            ->with('share_url', $url);
    }

    public function revoke(DiagnosticStudy $diagnosticStudy)
    {
        $user = auth()->user();
        if (!$user->hasPermission('studies.finalize')) {
            abort(403);
        }

        $diagnosticStudy->update([
            'share_token' => null,
            'share_expires_at' => null,
        ]);

        return redirect()
            ->route('diagnostic-studies.show', $diagnosticStudy)
            ->with('success', 'Share link revoked.');
    }

    /**
     * Public (token) view for referring clinicians — no login.
     */
    public function show(string $token)
    {
        $study = DiagnosticStudy::with([
            'patient:id,first_name,last_name,patient_id,sex',
            'testOrder.test:id,test_name',
            'reportedBy:id,first_name,last_name',
            'finalizedBy:id,first_name,last_name',
            'files',
        ])->where('share_token', $token)->firstOrFail();

        if (!$study->share_expires_at || $study->share_expires_at->isPast()) {
            abort(410, 'This share link has expired.');
        }

        $lab = $study->testOrder?->lab ?: Lab::find($study->lab_id);

        return view('reports.shared_study', [
            'study' => $study,
            'lab' => $lab,
        ]);
    }

    public function pdf(string $token)
    {
        $study = DiagnosticStudy::with([
            'patient',
            'testOrder.test',
            'reportedBy',
            'finalizedBy',
        ])->where('share_token', $token)->firstOrFail();

        if (!$study->share_expires_at || $study->share_expires_at->isPast()) {
            abort(410, 'This share link has expired.');
        }

        $lab = $study->testOrder?->lab ?: Lab::find($study->lab_id);
        if ($lab) {
            $lab->header_base64 = $this->imageToBase64($lab->header_image_path ?? null);
            $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path ?? null);
        } else {
            $lab = new Lab(['name' => config('app.name')]);
        }

        $view = $study->service_type === 'ecg' ? 'reports.ecg_report' : 'reports.imaging_report';
        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])
            ->loadView($view, [
                'study' => $study,
                'lab' => $lab,
                'is_pdf' => true,
            ]);

        $name = Str::slug(($study->patient->first_name ?? '') . ' ' . ($study->patient->last_name ?? ''), '_') ?: 'report';

        return $pdf->download("Shared_Report_{$name}.pdf");
    }
}

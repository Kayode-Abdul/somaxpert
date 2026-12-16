<?php

namespace App\Http\Controllers;

use App\Models\TestResult;
use App\Models\TestOrder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Requests\StoreTestResultRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Mail;
use App\Mail\ResultShared;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Traits\HandlesImages;
use App\Models\CriticalAlert;
use App\Services\CriticalValueService;
use App\Services\QcGateService;
use App\Services\ResultAmendmentService;
use Illuminate\Validation\ValidationException;



class TestResultController extends Controller
{
    use HandlesImages;
    public function index(Request $request)
    {
        $this->authorize('orders.view');
        // Query to get unique order_numbers that have at least one test result.
        // Use INNER JOIN instead of has('result') so SQLite never falls back to an O(N*M) correlated scan.
        $query = TestOrder::query()
            ->join('test_results', function ($join) {
                $join->on('test_orders.id', '=', 'test_results.test_order_id')
                    ->whereNull('test_results.deleted_at');
            })
            ->with(['patient'])
            ->select('test_orders.order_number', 'test_orders.patient_id')
            ->selectRaw('MAX(test_orders.created_at) as latest_created_at')
            ->groupBy('test_orders.order_number', 'test_orders.patient_id');

        if ($request->filled('patient_type') && $request->patient_type !== 'all') {
            $patientType = $request->patient_type;
            $query->where(function ($q) use ($patientType) {
                $q->where('test_orders.patient_type', $patientType)
                  ->orWhere(function ($sq) use ($patientType) {
                      $sq->where(function ($inner) {
                          $inner->whereNull('test_orders.patient_type')
                                ->orWhere('test_orders.patient_type', '');
                      })->whereHas('patient', function ($pq) use ($patientType) {
                          $pq->where('patient_type', $patientType);
                      });
                  });
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('test_orders.order_number', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($sq) use ($search) {
                        $sq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('patient_id', 'like', "%{$search}%")
                            ->orWhere(function($concatQuery) use ($search) {
                                $isSqlite = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite';
                                $concatStr = $isSqlite ? "first_name || ' ' || last_name" : "CONCAT(first_name, ' ', last_name)";
                                $concatQuery->where(\Illuminate\Support\Facades\DB::raw($concatStr), 'like', "%{$search}%");
                            });
                    });
            });
        }

        $groupedOrders = $query->orderBy('latest_created_at', 'desc')->paginate(15)->withQueryString();

        // Attach all results to each group using indexed test_order_id lookup (avoids whereHas scan)
        $orderNumbers = $groupedOrders->pluck('order_number')->filter()->values()->toArray();
        $batchOrderIds = !empty($orderNumbers)
            ? TestOrder::whereIn('order_number', $orderNumbers)->pluck('id')->toArray()
            : [];
        $allResults = !empty($batchOrderIds)
            ? TestResult::whereIn('test_order_id', $batchOrderIds)
                ->with(['testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'testOrder.patient', 'testOrder.hospital'])
                ->orderBy('test_order_id', 'asc')
                ->get()
                ->groupBy(function ($result) {
                    return ($result->testOrder->order_number ?? '') . '_' . ($result->testOrder->patient_id ?? '');
                })
            : collect([]);

        // One aggregate query for batch balances (avoids N+1 at 70k+ order volumes).
        $batchTotals = !empty($orderNumbers)
            ? TestOrder::query()
                ->whereIn('order_number', $orderNumbers)
                ->select('order_number')
                ->selectRaw('SUM(price) as total_price')
                ->selectRaw('SUM(COALESCE(discount, 0)) as total_discount')
                ->selectRaw('SUM(amount_paid) as total_paid')
                ->groupBy('order_number')
                ->get()
                ->keyBy('order_number')
            : collect([]);

        $transformed = $groupedOrders->getCollection()->map(function ($order) use ($allResults, $batchTotals) {
            $key = $order->order_number . '_' . $order->patient_id;
            $order->results = $allResults->get($key, collect([]));
            if ($order->results->isEmpty()) return null;

            // Set aggregate properties for the UI
            $firstResult = $order->results->first();
            $order->patient = $firstResult->testOrder?->patient;
            $order->is_abnormal = $order->results->contains('is_abnormal', true);
            $order->is_critical = $order->results->contains('is_critical', true);
            $order->is_amended = $order->results->contains('is_amended', true);
            $order->max_revision = (int) $order->results->max('revision');
            $order->created_at = $order->results->max('created_at');
            
            // Determine combined verification status
            $order->verified_at = $order->results->every(fn($r) => $r->verified_at !== null)
                ? $order->results->max('verified_at')
                : null;
                
            $orderPatientType = $firstResult->testOrder?->patient_type ?? $order->patient?->patient_type;

            $totals = $batchTotals->get($order->order_number);
            $totalPrice = (float) ($totals->total_price ?? 0);
            $totalDiscount = (float) ($totals->total_discount ?? 0);
            $totalPaid = (float) ($totals->total_paid ?? 0);
            $batchBalance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);
            
            $order->orderPatientType = $orderPatientType;
            $order->batchBalance = $batchBalance;

            $order->hospitalBlocked = $firstResult->testOrder && $firstResult->testOrder->hospital 
                ? $firstResult->testOrder->hospital->receipt_blocked 
                : false;

            return $order;
        })->filter()->values();

        $groupedOrders->setCollection($transformed);

        $openCriticalCount = CriticalAlert::query()->open()->count();

        return Inertia::render('TestResults/Index', [
            'results' => $groupedOrders,
            'filters' => $request->only(['search', 'patient_type']),
            'openCriticalCount' => $openCriticalCount,
        ]);
    }

    public function show(string $orderNumber)
    {
        return Inertia::render('TestResults/Show', $this->reportPayload($orderNumber));
    }

    public function standardReport(string $orderNumber)
    {
        return Inertia::render('TestResults/StandardReport', $this->reportPayload($orderNumber));
    }

    /**
     * Shared payload for classic Show report and Standard Report layouts.
     */
    protected function reportPayload(string $orderNumber): array
    {
        $this->authorize('orders.view');
        $orderNumber = str_replace('-', '/', $orderNumber);
        $results = TestResult::whereHas('testOrder', function ($q) use ($orderNumber) {
            $q->where('order_number', $orderNumber);
        })->with([
            'testOrder.patient.hmo',
            'testOrder.hmo',
            'testOrder.test.category',
            'testOrder.test.parent',
            'testOrder.test.subTests',
            'verifiedBy',
            'enteredBy',
            'testOrder.lab',
            'testOrder.hospital',
            'testOrder.doctor',
            'criticalAlerts.acknowledgedBy',
            'criticalAlerts.detectedBy',
            'openCriticalAlerts',
            'revisions.amendedBy',
            'amendedBy',
        ])->orderBy('test_order_id', 'asc')->get();

        if ($results->isEmpty()) {
            abort(404);
        }

        $firstResult = $results->first();

        $orders = TestOrder::where('order_number', $orderNumber)->get();
        $firstOrder = $orders->first();

        $totalPrice = $orders->sum('price');
        $totalDiscount = $orders->sum('discount');
        $totalPaid = $orders->sum('amount_paid');
        $batchBalance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);

        $criticalAlerts = $results->flatMap(fn ($r) => $r->criticalAlerts)->values();

        return [
            'results' => $results,
            'lab' => $firstResult->testOrder?->lab,
            'order_number' => $orderNumber,
            'hospitalBlocked' => $firstOrder?->hospital ? $firstOrder->hospital->receipt_blocked : false,
            'batchBalance' => $batchBalance,
            'orderPatientType' => $firstOrder?->patient_type ?? $firstOrder?->patient?->patient_type,
            'criticalAlerts' => $criticalAlerts,
        ];
    }

    public function store(StoreTestResultRequest $request)
    {
        $this->authorize('results.enter');
        $validated = $request->validated();
        $testOrder = TestOrder::with('test')->findOrFail($validated['test_order_id']);

        if (empty($validated['reference_range'])) {
            $patient = $testOrder->patient;
            $test = $testOrder->test;

            // Determine age group
            $isChild = false;
            if (strcasecmp($patient->age_group, 'child') === 0) {
                $isChild = true;
            } elseif (strcasecmp($patient->age_group, 'adult') === 0) {
                $isChild = false;
            } elseif ($patient->date_of_birth) {
                try {
                    $isChild = \Carbon\Carbon::parse($patient->date_of_birth)->diffInYears(now()) < 18;
                } catch (\Throwable $e) {
                    $isChild = false;
                }
            }

            // Priority: sex-specific > age-specific > general
            if (strcasecmp($patient->sex, 'Male') === 0 && !empty($test->reference_range_male)) {
                $validated['reference_range'] = $test->reference_range_male;
            } elseif (strcasecmp($patient->sex, 'Female') === 0 && !empty($test->reference_range_female)) {
                $validated['reference_range'] = $test->reference_range_female;
            } elseif ($isChild && !empty($test->reference_range_child)) {
                $validated['reference_range'] = $test->reference_range_child;
            } elseif (!$isChild && !empty($test->reference_range_adult)) {
                $validated['reference_range'] = $test->reference_range_adult;
            } else {
                $validated['reference_range'] = $test->reference_range;
            }
        }

        try {
            if (empty($validated['units'])) {
                $validated['units'] = $testOrder->test->units;
            }

            // Track who entered/updated the result (used for dual signatory reports).
            $validated['entered_by'] = auth()->id();

            $existing = TestResult::where('test_order_id', $validated['test_order_id'])->first();
            $amendReason = trim((string) ($validated['amend_reason'] ?? ''));
            unset($validated['amend_reason']);

            $amendmentService = app(ResultAmendmentService::class);
            $wasAmendment = false;

            if ($existing && $amendmentService->isLocked($existing)) {
                $user = auth()->user();
                $canAmend = $user && (
                    $user->hasPermission('results.amend')
                    || $user->hasPermission('results.edit')
                    || $user->hasPermission('results.enter')
                );
                if (!$canAmend) {
                    abort(403, 'Not authorized to amend locked results.');
                }
                $validated = $amendmentService->prepareAmendment($existing, $validated, $amendReason);
                $wasAmendment = true;
            }

            $result = TestResult::updateOrCreate(
                ['test_order_id' => $validated['test_order_id']],
                $validated
            );

            // Update order status if result or subtests are provided
            if (!empty($result->result_value) || !empty($result->subtest_results)) {
                $result->testOrder->update(['status' => 'completed']);
            }

            $hits = app(CriticalValueService::class)->syncForResult($result->fresh(['testOrder.test']));
            $flash = [
                'success' => $wasAmendment
                    ? 'Result amended (Rev ' . $result->revision . '). Re-verification required.'
                    : 'Result recorded successfully.',
            ];
            if (count($hits) > 0) {
                $flash['warning'] = 'Critical value detected — notify the clinician and acknowledge the alert.';
            }

            return redirect()->route('test-orders.show-batch', $testOrder->order_number)
                ->with($flash);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error("Failed to save test result: " . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to save result. Please check your inputs and try again.');
        }
    }

    public function verify(Request $request, TestResult $testResult)
    {
        $this->authorize('verify', $testResult);

        app(QcGateService::class)->assertVerifyAllowed($testResult);

        $testResult->update([
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);

        app(CriticalValueService::class)->syncForResult($testResult->fresh(['testOrder.test']));

        return redirect()->back()->with('success', 'Result verified successfully.');
    }

    public function acknowledgeCritical(Request $request, CriticalAlert $criticalAlert)
    {
        $user = $request->user();
        $canAck = $user && (
            $user->hasPermission('results.critical.ack')
            || $user->hasPermission('results.verify')
        );

        if (!$canAck) {
            abort(403, 'Not authorized to acknowledge critical values.');
        }

        if ($user->lab_id && (int) $criticalAlert->lab_id !== (int) $user->lab_id && !$user->is_super_admin) {
            abort(403, 'Critical alert does not belong to your lab.');
        }

        if ($criticalAlert->acknowledged_at) {
            return redirect()->back()->with('success', 'Critical alert was already acknowledged.');
        }

        $validated = $request->validate([
            'notified_to' => 'required|string|max:255',
            'ack_note' => 'nullable|string|max:2000',
        ]);

        $criticalAlert->update([
            'notified_to' => $validated['notified_to'],
            'ack_note' => $validated['ack_note'] ?? null,
            'acknowledged_by' => $user->id,
            'acknowledged_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Critical value acknowledged.');
    }

    private function checkPaymentRestriction(string $orderNumber)
    {
        $orderNumber = str_replace('-', '/', $orderNumber);
        $orders = TestOrder::where('order_number', $orderNumber)->get();
        if ($orders->isEmpty()) {
            return;
        }

        $firstOrder = $orders->first();

        // Hospital block restriction
        if ($firstOrder->hospital && $firstOrder->hospital->receipt_blocked) {
            abort(403, 'Access to results is blocked for this hospital.');
        }

        // Walk-in balance restriction
        if ($firstOrder->patient_type === 'walk-in') {
            $totalPrice = $orders->sum('price');
            $totalDiscount = $orders->sum('discount');
            $totalPaid = $orders->sum('amount_paid');
            $balance = ($totalPrice - $totalDiscount) - $totalPaid;

            if ($balance > 0.01) {
                abort(403, 'Walk-in results cannot be downloaded, printed, or emailed until the balance is fully paid.');
            }
        }
    }

    private function markAsPrinted($results)
    {
        $firstResult = $results->first();
        if ($firstResult && !$firstResult->printed_at) {
            $now = now();
            foreach ($results as $result) {
                if (!$result->printed_at) {
                    $result->update(['printed_at' => $now]);
                }
            }
        }
    }

    /**
     * Attach base64 signatures for verifier + result enterer, and inline note images.
     */
    private function attachResultSignatureImages($results): void
    {
        foreach ($results as $result) {
            if ($result->verifiedBy && $result->verifiedBy->signature_path) {
                $result->verifiedBy->signature_base64 = $this->imageToBase64($result->verifiedBy->signature_path);
            }
            if ($result->enteredBy && $result->enteredBy->signature_path) {
                $result->enteredBy->signature_base64 = $this->imageToBase64($result->enteredBy->signature_path);
            }

            if ($result->notes) {
                $result->notes = preg_replace_callback('/<img[^>]+src=(["\'])(.*?)\1/i', function ($match) {
                    $url = $match[2];
                    if (str_starts_with($url, 'data:')) {
                        return $match[0];
                    }
                    $base64 = $this->imageToBase64($url);
                    if ($base64) {
                        return str_replace($url, $base64, $match[0]);
                    }
                    return $match[0];
                }, $result->notes);
            }
        }
    }

    /**
     * Signature-pad plate used behind handwritten signatures on PDFs.
     * Prefers lab-uploaded pad; falls back to default public SVG rasterized to PNG
     * (DomPDF handles SVG inconsistently). Large pads are downscaled for reliable embed.
     */
    private function signaturePadBase64($lab = null): ?string
    {
        if ($lab && !empty($lab->signature_pad_path)) {
            $uploaded = $this->imageToBase64($lab->signature_pad_path);
            if ($uploaded) {
                return $this->resizeDataUriForPdf($uploaded, 640, 360) ?: $uploaded;
            }
        }

        $path = public_path('signature-pad.svg');
        if (!is_file($path)) {
            return null;
        }

        $svg = (string) file_get_contents($path);
        $raster = $this->svgToPngDataUri($svg, 560, 200);
        if ($raster) {
            return $raster;
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Downscale a data-URI image for DomPDF embedding (keeps aspect ratio).
     */
    private function resizeDataUriForPdf(string $dataUri, int $maxWidth, int $maxHeight): ?string
    {
        if (!preg_match('#^data:(image/[^;]+);base64,(.+)$#s', $dataUri, $m)) {
            return null;
        }

        $binary = base64_decode($m[2], true);
        if ($binary === false || $binary === '') {
            return null;
        }

        if (!function_exists('imagecreatefromstring')) {
            return null;
        }

        $src = @imagecreatefromstring($binary);
        if (!$src) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 1 || $h < 1) {
            imagedestroy($src);
            return null;
        }

        if ($w <= $maxWidth && $h <= $maxHeight) {
            imagedestroy($src);
            return $dataUri;
        }

        $scale = min($maxWidth / $w, $maxHeight / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, $transparent);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagepng($dst, null, 6);
        $png = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        if (!$png) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /**
     * Rasterize a simple SVG pad to PNG when Imagick is available.
     */
    private function svgToPngDataUri(string $svg, int $width, int $height): ?string
    {
        if (!class_exists(\Imagick::class)) {
            return null;
        }

        try {
            $img = new \Imagick();
            $img->setResolution(144, 144);
            $img->readImageBlob($svg);
            $img->setImageFormat('png');
            $img->resizeImage($width, $height, \Imagick::FILTER_LANCZOS, 1, true);
            $png = $img->getImageBlob();
            $img->clear();
            $img->destroy();

            return $png ? 'data:image/png;base64,' . base64_encode($png) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function downloadPdf(string $orderNumber)
    {
        $this->authorize('orders.view');
        $orderNumber = $this->resolveOrderNumber($orderNumber);
        $this->checkPaymentRestriction($orderNumber);
        $query = TestResult::whereHas('testOrder', function ($q) use ($orderNumber) {
            $q->where('order_number', $orderNumber);
        });

        if (request()->has('selected')) {
            $selectedIds = explode(',', request()->selected);
            if (!empty($selectedIds)) {
                $query->whereIn('id', $selectedIds);
            }
        }

        $results = $query->with(['testOrder.patient.hmo', 'testOrder.hmo', 'testOrder.test.category', 'testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'enteredBy', 'testOrder.lab', 'testOrder.hospital', 'testOrder.doctor'])->orderBy('test_order_id', 'asc')->get();

        if ($results->isEmpty()) {
            abort(404);
        }

        $firstResult = $results->first();
        $this->markAsPrinted($results);
        $lab = $firstResult->testOrder->lab;

        // Convert images to Base64 for PDF
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);
        $lab->signature_pad_base64 = $this->signaturePadBase64($lab);

        $this->attachResultSignatureImages($results);

        // Generate QR code base64
        $patient = $firstResult->testOrder->patient;
        $verifiedBy = $firstResult->verifiedBy;
        
        $qrText = "Lab Result Verification\nPatient: {$patient->first_name} {$patient->last_name}\nOrder: {$orderNumber}\nVerified By: " . 
                  ($verifiedBy ? "{$verifiedBy->first_name} {$verifiedBy->last_name}" : "Pending") . "\nLab: " . 
                  ($lab->name ?? 'Global Diagnostics') . "\n" . 
                  ($lab->address ?? '') . "\n" . 
                  ($lab->phone ?? '');
        $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qrText);
        $lab->qr_code_base64 = $this->externalImageToBase64($qrCodeUrl);

        // Log the download
        \App\Models\AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'downloaded_pdf',
            'table_name' => 'test_results',
            'record_id' => $firstResult->id, // Use the first result ID as reference
            'new_values' => ['order_number' => $orderNumber],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'lab_id' => auth()->user()->lab_id
        ]);

        $format = strtolower((string) request()->query('format', 'classic'));
        $view = $format === 'standard' ? 'reports.standard_lab_report' : 'reports.lab_report';
        $prefix = $format === 'standard' ? 'Standard_Lab_Report_' : 'Lab_Report_';

        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])->loadView($view, [
            'results' => $results,
            'lab' => $lab,
            'orderNumber' => $orderNumber
        ]);

        $patient = $results->first()->testOrder->patient;
        $patientName = Str::slug($patient->first_name . ' ' . $patient->last_name, '_');
        
        return $pdf->download("{$prefix}{$patientName}.pdf");
    }

    public function generateZip(string $orderNumber)
    {
        $this->authorize('orders.view');
        $orderNumber = $this->resolveOrderNumber($orderNumber);
        $this->checkPaymentRestriction($orderNumber);

        $firstOrder = TestOrder::where('order_number', $orderNumber)->with('patient')->first();
        if (!$firstOrder || !$firstOrder->patient) {
            abort(404, 'Order not found.');
        }

        $patient = $firstOrder->patient;
        $patientName = Str::slug(trim($patient->first_name . ' ' . $patient->last_name), '_') ?: 'patient';
        $orderSlug = Str::slug(str_replace('/', '-', $orderNumber), '_');

        $format = strtolower((string) request()->query('format', 'classic'));
        $isStandard = $format === 'standard';
        $pdfName = ($isStandard ? 'Standard_Lab_Report_' : 'Lab_Report_') . "{$patientName}_{$orderSlug}.pdf";
        $zipName = ($isStandard ? 'Standard_Lab_Report_' : 'Lab_Report_') . "{$patientName}_{$orderSlug}.zip";
        $view = $isStandard ? 'reports.standard_lab_report' : 'reports.lab_report';

        try {
            $zipPath = \App\Support\PublicSharePath::path($zipName, 'pdfs');
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Unable to create pdfs directory.'], 500);
        }

        $query = TestResult::whereHas('testOrder', function ($q) use ($orderNumber) {
            $q->where('order_number', $orderNumber);
        });

        if (request()->filled('selected')) {
            $selectedIds = array_filter(explode(',', (string) request()->query('selected')));
            if (!empty($selectedIds)) {
                $query->whereIn('id', $selectedIds);
            }
        }

        $results = $query->with([
            'testOrder.patient.hmo',
            'testOrder.hmo',
            'testOrder.test.category',
            'testOrder.test.parent',
            'testOrder.test.subTests',
            'verifiedBy',
            'enteredBy',
            'testOrder.lab',
            'testOrder.hospital',
            'testOrder.doctor',
        ])->orderBy('test_order_id', 'asc')->get();

        if ($results->isEmpty()) {
            abort(404);
        }

        $this->markAsPrinted($results);

        $lab = $results->first()->testOrder->lab;
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);
        $lab->signature_pad_base64 = $this->signaturePadBase64($lab);
        $this->attachResultSignatureImages($results);

        $qrText = "VALID RESULT\nOrder ID: " . $orderNumber . "\n" . ($lab->name ?? 'Global Diagnostics') . "\n" . ($lab->address ?? '') . "\n" . ($lab->phone ?? '');
        $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qrText);
        $lab->qr_code_base64 = $this->externalImageToBase64($qrCodeUrl);

        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])
            ->loadView($view, [
                'results' => $results,
                'lab' => $lab,
                'orderNumber' => $orderNumber,
            ]);
        $pdfContent = $pdf->output();

        // Always overwrite existing zip for this order/patient.
        if (is_file($zipPath)) {
            @unlink($zipPath);
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return response()->json(['error' => 'Failed to create zip archive.'], 500);
        }

        $zip->addFromString($pdfName, $pdfContent);
        $zip->close();

        // Mirror into Laravel public/ when docroot is public_html elsewhere.
        $laravelMirror = public_path('pdfs' . DIRECTORY_SEPARATOR . $zipName);
        if ($laravelMirror !== $zipPath) {
            @copy($zipPath, $laravelMirror);
        }

        $publicUrl = \App\Support\PublicSharePath::url($zipName, 'pdfs');

        return response()->json([
            'url' => $publicUrl,
            'file_name' => $zipName,
            'pdf_name' => $pdfName,
            'lab_name' => $lab->name ?? 'Laboratory',
            'patient_name' => trim($patient->first_name . ' ' . $patient->last_name),
            'order_number' => $orderNumber,
        ]);
    }

    /**
     * Normalize order numbers that arrive URL-encoded with dashes instead of slashes.
     */
    protected function resolveOrderNumber(string $orderNumber): string
    {
        return str_replace('-', '/', $orderNumber);
    }

    public function logPrint(Request $request)
    {
        $this->authorize('orders.view');
        $request->validate([
            'order_number' => 'required|string',
            'result_id' => 'required|integer'
        ]);

        $orderNumber = $this->resolveOrderNumber($request->order_number);
        \App\Models\AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'printed_report',
            'table_name' => 'test_results',
            'record_id' => $request->result_id,
            'new_values' => ['order_number' => $orderNumber],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'lab_id' => auth()->user()->lab_id
        ]);

        $query = TestResult::whereHas('testOrder', function ($q) use ($orderNumber) {
            $q->where('order_number', $orderNumber);
        });
        $results = $query->get();
        if ($results->isNotEmpty()) {
            $this->markAsPrinted($results);
        }

        return response()->json(['message' => 'Print logged successfully']);
    }

    public function email(Request $request, string $orderNumber)
    {
        $this->authorize('orders.view');
        $orderNumber = $this->resolveOrderNumber($orderNumber);
        $this->checkPaymentRestriction($orderNumber);
        $request->validate([
            'email' => 'required|email',
        ]);

        $query = TestResult::whereHas('testOrder', function ($q) use ($orderNumber) {
            $q->where('order_number', $orderNumber);
        });

        if (request()->has('selected')) {
            $selectedIds = explode(',', request()->selected);
            if (!empty($selectedIds)) {
                $query->whereIn('id', $selectedIds);
            }
        }

        $results = $query->with(['testOrder.patient.hmo', 'testOrder.hmo', 'testOrder.test.category', 'testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'enteredBy', 'testOrder.lab', 'testOrder.hospital', 'testOrder.doctor'])->orderBy('test_order_id', 'asc')->get();

        if ($results->isEmpty()) {
            abort(404);
        }

        $this->markAsPrinted($results);

        $lab = $results->first()->testOrder->lab;
        // Convert images to Base64 for PDF
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);
        $lab->signature_pad_base64 = $this->signaturePadBase64($lab);

        $this->attachResultSignatureImages($results);

        // Generate QR Code Base64
        $qrText = "VALID RESULT\n" . 
                  "Order ID: " . $orderNumber . "\n" .
                  ($lab->name ?? 'Global Diagnostics') . "\n" . 
                  ($lab->address ?? '') . "\n" . 
                  ($lab->phone ?? '');
        $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qrText);
        $lab->qr_code_base64 = $this->externalImageToBase64($qrCodeUrl);

        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])->loadView('reports.lab_report', [
            'results' => $results,
            'lab' => $lab,
            'orderNumber' => $orderNumber
        ]);
        $pdfContent = $pdf->output();

        Mail::to($request->email)->send(new ResultShared($results->first(), $pdfContent));

        return redirect()->back()->with('success', 'Full lab report sent successfully via email.');
    }



    public function uploadImage(Request $request)
    {
        $this->authorize('results.enter');

        $request->validate([
            'file' => \App\Support\ImageUpload::rules(true, 10240),
        ]);

        if ($request->hasFile('file')) {
            // Scope folder to the current lab
            $labId = auth()->user()->lab_id;
            $directory = 'public/tinymce_images/lab_' . $labId;

            $file = $request->file('file');
            $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $safeName = \Str::slug($originalName) ?: 'image';
            // Extension from detected mime — never trust the client filename
            $filename = $safeName . '_' . uniqid() . '.' . \App\Support\ImageUpload::safeExtension($file);

            // Store on canonical 'public' disk and mirror to legacy 'public_html' if it points elsewhere
            $path = $file->storeAs($directory, $filename, 'public');
            \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');

            $publicRoot = realpath((string) config('filesystems.disks.public.root')) ?: (string) config('filesystems.disks.public.root');
            $publicHtmlRoot = config('filesystems.disks.public_html.root');
            if (is_string($publicHtmlRoot) && $publicHtmlRoot !== '') {
                $resolvedPublicHtml = realpath($publicHtmlRoot) ?: $publicHtmlRoot;
                if (rtrim(str_replace('\\', '/', $resolvedPublicHtml), '/') !== rtrim(str_replace('\\', '/', $publicRoot), '/')) {
                    try {
                        $src = \Storage::disk('public')->path($path);
                        if (is_file($src)) {
                            \Storage::disk('public_html')->put($path, file_get_contents($src));
                        }
                    } catch (\Throwable $e) {
                        Log::warning('TinyMCE upload mirror to public_html failed: ' . $e->getMessage());
                    }
                }
            }

            // Root-relative URL so synced notes render cleanly on both cloud and desktop offline
            $url = '/storage/' . ltrim(str_replace('\\', '/', $path), '/');

            return response()->json(['location' => $url]);
        }

        return response()->json(['error' => 'No file uploaded'], 400);
    }

    public function getImagesList()
    {
        $this->authorize('results.enter');

        $labId = auth()->user()->lab_id;
        $directories = ['public/tinymce_images/lab_' . $labId, 'tinymce_images/lab_' . $labId];
        $disks = array_values(array_unique(array_filter([
            'public',
            config('filesystems.disks.public_html') ? 'public_html' : null,
        ])));

        $seen = [];
        $images = [];
        foreach ($disks as $disk) {
            foreach ($directories as $directory) {
                if (!\Storage::disk($disk)->exists($directory)) {
                    continue;
                }
                foreach (\Storage::disk($disk)->files($directory) as $file) {
                    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'], true)) {
                        continue;
                    }
                    $rawName = basename($file);
                    if (isset($seen[$rawName])) {
                        continue;
                    }
                    $seen[$rawName] = true;

                    // Try to clean up the name for the dropdown display (remove extension and hex)
                    // Matches standard uploads like: "my-signature_64a1b2c3.png"
                    $cleanTitle = preg_replace('/_[a-z0-9]+\.[a-z0-9]+$/i', '', $rawName);
                    if ($cleanTitle === $rawName) {
                        $cleanTitle = pathinfo($rawName, PATHINFO_FILENAME);
                    }
                    $cleanTitle = ucwords(str_replace(['-', '_'], ' ', $cleanTitle));

                    $images[] = [
                        'title' => $cleanTitle,
                        'value' => '/storage/' . ltrim(str_replace('\\', '/', $file), '/'),
                    ];
                }
            }
        }

        // Sort descending by time (newest first)
        usort($images, function($a, $b) {
            return strcasecmp($b['title'], $a['title']);
        });

        return response()->json($images);
    }
}
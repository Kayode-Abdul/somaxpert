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



class TestResultController extends Controller
{
    use HandlesImages;
    public function index(Request $request)
    {
        $this->authorize('orders.view');
        // Query to get unique order_numbers that have at least one test result
        $query = TestOrder::has('result')
            ->with(['patient'])
            ->select('order_number', 'patient_id')
            ->selectRaw('MAX(created_at) as latest_created_at')
            ->groupBy('order_number', 'patient_id');

        if ($request->filled('patient_type') && $request->patient_type !== 'all') {
            $patientType = $request->patient_type;
            $query->where(function ($q) use ($patientType) {
                $q->where('patient_type', $patientType)
                  ->orWhere(function ($sq) use ($patientType) {
                      $sq->where(function ($inner) {
                          $inner->whereNull('patient_type')
                                ->orWhere('patient_type', '');
                      })->whereHas('patient', function ($pq) use ($patientType) {
                          $pq->where('patient_type', $patientType);
                      });
                  });
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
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

        // Attach all results to each group using eager loading
        $orderNumbers = $groupedOrders->pluck('order_number')->toArray();
        $allResults = TestResult::whereHas('testOrder', function ($q) use ($orderNumbers) {
            $q->whereIn('order_number', $orderNumbers);
        })->with(['testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'testOrder.patient', 'testOrder.hospital'])
          ->orderBy('test_order_id', 'asc')
          ->get()
          ->groupBy(function ($result) {
              return ($result->testOrder->order_number ?? '') . '_' . ($result->testOrder->patient_id ?? '');
          });

        $transformed = $groupedOrders->getCollection()->map(function ($order) use ($allResults) {
            $key = $order->order_number . '_' . $order->patient_id;
            $order->results = $allResults->get($key, collect([]));
            if ($order->results->isEmpty()) return null;

            // Set aggregate properties for the UI
            $firstResult = $order->results->first();
            $order->patient = $firstResult->testOrder?->patient;
            $order->is_abnormal = $order->results->contains('is_abnormal', true);
            $order->created_at = $order->results->max('created_at');
            
            // Determine combined verification status
            $order->verified_at = $order->results->every(fn($r) => $r->verified_at !== null)
                ? $order->results->max('verified_at')
                : null;
                
            $orderPatientType = $firstResult->testOrder?->patient_type ?? $order->patient?->patient_type;
            
            // Calculate exact balance from the database, not just from the subset of orders with results
            $allOrdersInBatch = TestOrder::where('order_number', $order->order_number)->get();
            $totalPrice = $allOrdersInBatch->sum('price');
            $totalDiscount = $allOrdersInBatch->sum('discount');
            $totalPaid = $allOrdersInBatch->sum('amount_paid');
            $batchBalance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);
            
            $order->orderPatientType = $orderPatientType;
            $order->batchBalance = $batchBalance;

            $order->hospitalBlocked = $firstResult->testOrder && $firstResult->testOrder->hospital 
                ? $firstResult->testOrder->hospital->receipt_blocked 
                : false;

            return $order;
        })->filter()->values();

        $groupedOrders->setCollection($transformed);

        return Inertia::render('TestResults/Index', [
            'results' => $groupedOrders,
            'filters' => $request->only(['search', 'patient_type']),
        ]);
    }

    public function show(string $orderNumber)
    {
        $this->authorize('orders.view');
        $orderNumber = str_replace('-', '/', $orderNumber);
        $results = TestResult::whereHas('testOrder', function ($q) use ($orderNumber) {
            $q->where('order_number', $orderNumber);
        })->with(['testOrder.patient.hmo', 'testOrder.hmo', 'testOrder.test.category', 'testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'testOrder.lab', 'testOrder.hospital', 'testOrder.doctor'])->orderBy('test_order_id', 'asc')->get();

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

        return Inertia::render('TestResults/Show', [
            'results' => $results,
            'lab' => $firstResult->testOrder?->lab,
            'order_number' => $orderNumber,
            'hospitalBlocked' => $firstOrder?->hospital ? $firstOrder->hospital->receipt_blocked : false,
            'batchBalance' => $batchBalance,
            'orderPatientType' => $firstOrder?->patient_type ?? $firstOrder?->patient?->patient_type,
        ]);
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

            $result = TestResult::updateOrCreate(
            ['test_order_id' => $validated['test_order_id']],
                $validated
            );

            // Update order status if result or subtests are provided
            if (!empty($result->result_value) || !empty($result->subtest_results)) {
                $result->testOrder->update(['status' => 'completed']);
            }

            return redirect()->route('test-orders.show-batch', $testOrder->order_number)
                ->with('success', 'Result recorded successfully.');
        } catch (\Exception $e) {
            Log::error("Failed to save test result: " . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to save result. Please check your inputs and try again.');
        }
    }

    public function verify(Request $request, TestResult $testResult)
    {
        $this->authorize('verify', $testResult);

        $testResult->update([
            'verified_by' => auth()->id(),
            'verified_at' => now(),
        ]);

        return redirect()->back()->with('success', 'Result verified successfully.');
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

    public function downloadPdf(string $orderNumber)
    {
        $this->authorize('orders.view');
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

        $results = $query->with(['testOrder.patient.hmo', 'testOrder.hmo', 'testOrder.test.category', 'testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'testOrder.lab', 'testOrder.hospital', 'testOrder.doctor'])->orderBy('test_order_id', 'asc')->get();

        if ($results->isEmpty()) {
            abort(404);
        }

        $firstResult = $results->first();
        $this->markAsPrinted($results);
        $lab = $firstResult->testOrder->lab;

        // Convert images to Base64 for PDF
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);
        
        foreach ($results as $result) {
            if ($result->verifiedBy && $result->verifiedBy->signature_path) {
                $result->verifiedBy->signature_base64 = $this->imageToBase64($result->verifiedBy->signature_path);
            }

            // Parse notes to convert embedded image URLs to Base64
            if ($result->notes) {
                $result->notes = preg_replace_callback('/<img[^>]+src=(["\'])(.*?)\1/i', function ($match) {
                    $url = $match[2];
                    if (str_starts_with($url, 'data:')) return $match[0]; // Already base64
                    $base64 = $this->imageToBase64($url);
                    if ($base64) {
                        return str_replace($url, $base64, $match[0]);
                    }
                    return $match[0];
                }, $result->notes);
            }
        }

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

        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])->loadView('reports.lab_report', [
            'results' => $results,
            'lab' => $lab,
            'orderNumber' => $orderNumber
        ]);

        $patient = $results->first()->testOrder->patient;
        $patientName = Str::slug($patient->first_name . ' ' . $patient->last_name, '_');
        
        return $pdf->download("Lab_Report_{$patientName}.pdf");
    }

    public function generateZip(string $orderNumber)
    {
        $this->authorize('orders.view');
        $this->checkPaymentRestriction($orderNumber);
        $patient = TestOrder::where('order_number', $orderNumber)->first()->patient;
        $patientName = Str::slug($patient->first_name . ' ' . $patient->last_name, '_');
        $zipName = "Lab_Report_{$patientName}.zip";
        $pdfName = "Lab_Report_{$patientName}.pdf";
        
        $directory = public_path('pdfs');
        if (!file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        $zipPath = $directory . '/' . $zipName;

        // If file exists and is recent (last 30 mins), return it
        if (file_exists($zipPath) && (time() - filemtime($zipPath) < 1800)) {
            return response()->json(['url' => asset('pdfs/' . $zipName)]);
        }

        // Generate PDF
        $query = TestResult::whereHas('testOrder', function ($q) use ($orderNumber) {
            $q->where('order_number', $orderNumber);
        });

        if (request()->has('selected')) {
            $selectedIds = explode(',', request()->selected);
            if (!empty($selectedIds)) {
                $query->whereIn('id', $selectedIds);
            }
        }

        $results = $query->with(['testOrder.patient.hmo', 'testOrder.hmo', 'testOrder.test.category', 'testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'testOrder.lab', 'testOrder.hospital', 'testOrder.doctor'])->orderBy('test_order_id', 'asc')->get();

        if ($results->isEmpty()) abort(404);

        $this->markAsPrinted($results);

        $lab = $results->first()->testOrder->lab;
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);

        foreach ($results as $result) {
            if ($result->verifiedBy && $result->verifiedBy->signature_path) {
                $result->verifiedBy->signature_base64 = $this->imageToBase64($result->verifiedBy->signature_path);
            }

            // Parse notes to convert embedded image URLs to Base64
            if ($result->notes) {
                $result->notes = preg_replace_callback('/<img[^>]+src=(["\'])(.*?)\1/i', function ($match) {
                    $url = $match[2];
                    if (str_starts_with($url, 'data:')) return $match[0]; // Already base64
                    $base64 = $this->imageToBase64($url);
                    if ($base64) {
                        return str_replace($url, $base64, $match[0]);
                    }
                    return $match[0];
                }, $result->notes);
            }
        }

        // QR Code
        $qrText = "VALID RESULT\nOrder ID: " . $orderNumber . "\n" . ($lab->name ?? 'Global Diagnostics') . "\n" . ($lab->address ?? '') . "\n" . ($lab->phone ?? '');
        $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qrText);
        $lab->qr_code_base64 = $this->externalImageToBase64($qrCodeUrl);

        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'isRemoteEnabled' => true])->loadView('reports.lab_report', ['results' => $results, 'lab' => $lab, 'orderNumber' => $orderNumber]);
        $pdfContent = $pdf->output();

        // Create Zip
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === TRUE) {
            $zip->addFromString($pdfName, $pdfContent);
            $zip->close();
            return response()->json(['url' => asset('pdfs/' . $zipName)]);
        }

        return response()->json(['error' => 'Failed to generate zip'], 500);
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

        $results = $query->with(['testOrder.patient.hmo', 'testOrder.hmo', 'testOrder.test.category', 'testOrder.test.parent', 'testOrder.test.subTests', 'verifiedBy', 'testOrder.lab', 'testOrder.hospital', 'testOrder.doctor'])->orderBy('test_order_id', 'asc')->get();

        if ($results->isEmpty()) {
            abort(404);
        }

        $this->markAsPrinted($results);

        $lab = $results->first()->testOrder->lab;
        // Convert images to Base64 for PDF
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);
        
        foreach ($results as $result) {
            if ($result->verifiedBy && $result->verifiedBy->signature_path) {
                $result->verifiedBy->signature_base64 = $this->imageToBase64($result->verifiedBy->signature_path);
            }

            // Parse notes to convert embedded image URLs to Base64
            if ($result->notes) {
                $result->notes = preg_replace_callback('/<img[^>]+src=(["\'])(.*?)\1/i', function ($match) {
                    $url = $match[2];
                    if (str_starts_with($url, 'data:')) return $match[0]; // Already base64
                    $base64 = $this->imageToBase64($url);
                    if ($base64) {
                        return str_replace($url, $base64, $match[0]);
                    }
                    return $match[0];
                }, $result->notes);
            }
        }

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
            'file' => 'required|image|max:10240', // 10MB max
        ]);

        if ($request->hasFile('file')) {
            // Use their custom 'public_html' disk if available, otherwise 'public'
            $disk = config('filesystems.disks.public_html') ? 'public_html' : 'public';
            
            // Scope folder to the current lab
            $labId = auth()->user()->lab_id;
            $directory = 'public/tinymce_images/lab_' . $labId;
            
            // Get original name and make it safe
            $file = $request->file('file');
            $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $safeName = \Str::slug($originalName);
            $filename = $safeName . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            
            // Store file
            $path = $file->storeAs($directory, $filename, $disk);
            \App\Services\FileEncryptionService::encryptStoredFile($path, $disk);
            $url = \Storage::disk($disk)->url($path);
            
            return response()->json(['location' => $url]);
        }

        return response()->json(['error' => 'No file uploaded'], 400);
    }

    public function getImagesList()
    {
        $this->authorize('results.enter');

        $disk = config('filesystems.disks.public_html') ? 'public_html' : 'public';
        $labId = auth()->user()->lab_id;
        $directory = 'public/tinymce_images/lab_' . $labId;

        $images = [];
        if (\Storage::disk($disk)->exists($directory)) {
            $files = \Storage::disk($disk)->files($directory);
            foreach ($files as $file) {
                // Filter out non-image files if any
                $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'])) {
                    $rawName = basename($file);
                    
                    // Try to clean up the name for the dropdown display (remove extension and hex)
                    // Matches standard uploads like: "my-signature_64a1b2c3.png"
                    $cleanTitle = preg_replace('/_[a-z0-9]+\.[a-z0-9]+$/i', '', $rawName);
                    
                    // If it doesn't match our pattern, just strip the extension
                    if ($cleanTitle === $rawName) {
                        $cleanTitle = pathinfo($rawName, PATHINFO_FILENAME);
                    }
                    
                    // Convert dashes/underscores to spaces and capitalize
                    $cleanTitle = ucwords(str_replace(['-', '_'], ' ', $cleanTitle));

                    $images[] = [
                        'title' => $cleanTitle,
                        'value' => \Storage::disk($disk)->url($file),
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
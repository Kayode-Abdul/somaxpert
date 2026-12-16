<?php

namespace App\Http\Controllers;

use App\Models\TestOrder;
use App\Models\Patient;
use App\Models\Test;
use App\Models\LabPackage;
use App\Models\TestHmoPrice;
use App\Services\LabPackageOrderService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Requests\StoreTestOrderRequest;
use App\Http\Requests\UpdateTestOrderRequest;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Traits\HandlesImages;

class TestOrderController extends Controller
{
    use HandlesImages;

    /**
     * Generate a unique payment ID with collision retry.
     */
    private function generateUniquePaymentId(): string
    {
        do {
            $id = 'PAY-' . strtoupper(\Illuminate\Support\Str::random(12));
        } while (\App\Models\Payment::withTrashed()->where('payment_id', $id)->exists());

        return $id;
    }

    public function index(Request $request)
    {
        $this->authorize('orders.view');
        // Get unique order numbers with aggregated data
        $query = TestOrder::query();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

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
            $searchTerms = preg_split('/\s+/', trim($search));
            $query->where(function ($outer) use ($search, $searchTerms) {
                $outer->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('patient', function ($q) use ($search, $searchTerms) {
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

        $query->select([
            'order_number',
            'patient_id',
            DB::raw('MAX(hospital_id) as hospital_id'),
            DB::raw('MAX(doctor_id) as doctor_id'),
            DB::raw('MAX(ordered_by) as ordered_by'),
            DB::raw('MAX(ordered_at) as ordered_at'),
            DB::raw('SUM(price) as total_price'),
            DB::raw('SUM(discount) as total_discount'),
            DB::raw('SUM(amount_paid) as total_paid'),
            DB::raw('COUNT(*) as test_count'),
            DB::raw('GROUP_CONCAT(DISTINCT status) as statuses'),
        ])
        ->groupBy('order_number', 'patient_id');

        $groupedOrders = $query->orderByRaw('MAX(ordered_at) DESC')
            ->orderByRaw('MAX(id) DESC')
            ->paginate(15)
            ->withQueryString();

        
        // Eager load relations for the paginated items
        $groupedOrders->load(['patient', 'orderedBy', 'hospital', 'doctor']);

        // Get test names for each order using eager loading
        $orderNumbers = $groupedOrders->pluck('order_number')->toArray();
        $testsByOrder = TestOrder::whereIn('order_number', $orderNumbers)
            ->with('test')
            ->get()
            ->groupBy(function ($item) {
                return $item->order_number . '_' . $item->patient_id;
            });

        foreach ($groupedOrders as $order) {
            $batchKey = $order->order_number . '_' . $order->patient_id;
            $order->tests = isset($testsByOrder[$batchKey])
                ? $testsByOrder[$batchKey]->pluck('test.test_name')->toArray()
                : [];
            // Calculate balance with explicit casting
            $paid = (float)($order->total_paid ?? 0);
            $price = (float)($order->total_price ?? 0);
            $discount = (float)($order->total_discount ?? 0);
            
            $netAmount = max(0, $price - $discount);
            $calculatedBalance = max(0, $netAmount - $paid);
            
            // Set balance explicitly on the model attributes for the frontend
            $order->setAttribute('balance', $calculatedBalance);

            // Determine overall payment status
            if ($price <= 0.01) {
                // No price set or free
                $order->payment_status = 'paid';
            } elseif ($netAmount <= 0.01) {
                // Fully discounted
                $order->payment_status = 'paid';
            } elseif ($calculatedBalance <= 0.01) {
                // Fully paid (balance is zero)
                $order->payment_status = 'paid';
            } elseif ($paid > 0) {
                // Partially paid
                $order->payment_status = 'partial';
            } else {
                // Not paid yet
                $order->payment_status = 'pending';
            }

            // Determine overall workflow status
            $statusArray = explode(',', $order->statuses);
            if (in_array('pending', $statusArray)) {
                $order->status = 'pending';
            }
            elseif (in_array('collected', $statusArray)) {
                $order->status = 'collected';
            }
            elseif (in_array('processing', $statusArray)) {
                $order->status = 'processing';
            }
            else {
                $order->status = 'completed';
            }
        }

        return Inertia::render('TestOrders/Index', [
            'orders' => $groupedOrders,
            'filters' => $request->only(['search', 'status', 'patient_type']),
        ]);
    }

    public function show(string $orderNumber)
    {
        $this->authorize('orders.view');
        // Get all orders with the same order_number (the batch)
        $orders = TestOrder::with(['patient.hmo', 'test', 'orderedBy', 'result.revisions.amendedBy', 'hospital', 'doctor'])
            ->where('order_number', $orderNumber)
            ->get();

        if ($orders->isEmpty()) {
            abort(404);
        }

        $firstOrder = $orders->first();

        // Calculate batch totals
        $totalPrice = $orders->sum('price');
        $totalDiscount = $orders->sum('discount');
        $totalPaid = $orders->sum('amount_paid');
        $balance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);

        // Fetch suggestions based on past results for these tests to prevent spelling errors
        $testIds = $orders->pluck('test_id')->unique()->toArray();
        $suggestions = [];
        foreach ($testIds as $testId) {
            $pastResults = \App\Models\TestResult::whereHas('testOrder', function ($q) use ($testId) {
                $q->where('test_id', $testId);
            })->select('result_value', 'subtest_results')->latest()->limit(200)->get();
            
            $mainResults = [];
            $subResults = [];
            
            foreach ($pastResults as $res) {
                if (!empty($res->result_value)) {
                    $mainResults[] = $res->result_value;
                }
                if (!empty($res->subtest_results) && is_array($res->subtest_results)) {
                    foreach ($res->subtest_results as $key => $sub) {
                        if (isset($sub['value']) && !empty($sub['value'])) {
                            $subResults[$key][] = $sub['value'];
                        }
                    }
                }
            }
            
            if (!empty($mainResults)) {
                $suggestions[$testId]['main'] = array_values(array_unique($mainResults));
            }
            if (!empty($subResults)) {
                foreach ($subResults as $key => $vals) {
                    $suggestions[$testId]['sub'][$key] = array_values(array_unique($vals));
                }
            }
        }

        return Inertia::render('TestOrders/Show', [
            'orderNumber' => $orderNumber,
            'patient' => $firstOrder->patient,
            'orderedBy' => $firstOrder->orderedBy,
            'hospital' => $firstOrder->hospital,
            'doctor' => $firstOrder->doctor,
            'orderedAt' => $firstOrder->ordered_at,
            'notes' => $firstOrder->notes,
            'orders' => $orders,
            'sensitivities' => \App\Models\Sensitivity::where('lab_id', auth()->user()->lab_id)
                ->where('is_active', true)
                ->get(),
            'cultureIsolates' => \App\Models\CultureIsolate::where('lab_id', auth()->user()->lab_id)
                ->get(),
            'summary' => [
                'totalPrice' => $totalPrice,
                'totalDiscount' => $totalDiscount,
                'totalPaid' => $totalPaid,
                'balance' => $balance,
                'paymentStatus' => ($totalPrice - $totalDiscount) <= 0.001 ? 'paid' : ($balance <= 0.01 ? 'paid' : ($totalPaid > 0 ? 'partial' : 'pending')),
            ],
            'suggestions' => $suggestions,
            'hospitalBlocked' => $firstOrder->hospital ? $firstOrder->hospital->receipt_blocked : false,
        ]);
    }

    public function generateInvoice(string $orderNumber)
    {
        $this->authorize('orders.view');
        $orders = TestOrder::with(['patient.hmo', 'test', 'package', 'orderedBy', 'hospital', 'doctor'])
            ->where('order_number', $orderNumber)
            ->get();

        if ($orders->isEmpty()) {
            abort(404);
        }

        $lab = \App\Models\Lab::find(auth()->user()->lab_id);
        
        // Convert images to Base64 for Invoice PDF
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);

        $totalPrice = $orders->sum('price');
        $totalDiscount = $orders->sum('discount');
        $totalPaid = $orders->sum('amount_paid');
        $balance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);

        $pdf = Pdf::loadView('reports.invoice', [
            'orders' => $orders,
            'lab' => $lab,
            'totalPrice' => $totalPrice,
            'totalDiscount' => $totalDiscount,
            'totalPaid' => $totalPaid,
            'balance' => $balance,
            'patient' => $orders->first()->patient,
            'orderNumber' => $orderNumber,
            'orderedAt' => $orders->first()->ordered_at,
            'is_pdf' => true,
        ]);

        $patientName = Str::slug($orders->first()->patient->first_name . ' ' . $orders->first()->patient->last_name, '_');
        $safeOrderNumber = str_replace('/', '-', $orderNumber);
        return $pdf->download("Invoice_{$patientName}_{$safeOrderNumber}.pdf");
    }

    public function viewInvoice(string $orderNumber)
    {
        $this->authorize('orders.view');
        $orders = TestOrder::with(['patient.hmo', 'test', 'package', 'orderedBy', 'hospital', 'doctor'])
            ->where('order_number', $orderNumber)
            ->get();

        if ($orders->isEmpty()) {
            abort(404);
        }

        $lab = \App\Models\Lab::find(auth()->user()->lab_id);
        
        $totalPrice = $orders->sum('price');
        $totalDiscount = $orders->sum('discount');
        $totalPaid = $orders->sum('amount_paid');
        $balance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);

        return view('reports.invoice', [
            'orders' => $orders,
            'lab' => $lab,
            'totalPrice' => $totalPrice,
            'totalDiscount' => $totalDiscount,
            'totalPaid' => $totalPaid,
            'balance' => $balance,
            'patient' => $orders->first()->patient,
            'orderNumber' => $orderNumber,
            'orderedAt' => $orders->first()->ordered_at,
            'is_pdf' => false,
        ]);
    }

    public function generateReceipt(string $orderNumber)
    {
        $this->authorize('orders.view');

        $orders = TestOrder::with(['patient.hmo', 'test', 'package', 'orderedBy', 'hospital', 'doctor'])
            ->where('order_number', $orderNumber)
            ->get();

        if ($orders->isEmpty()) {
            abort(404);
        }

        $lab = \App\Models\Lab::find($orders->first()->lab_id);
        $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        $lab->footer_base64 = $this->imageToBase64($lab->footer_image_path);
        $lab->logo_base64 = $this->imageToBase64($lab->logo_path);

        $totalPrice = $orders->sum('price');
        $totalDiscount = $orders->sum('discount');
        $totalPaid = $orders->sum('amount_paid');
        $balance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);
        $payments = \App\Models\Payment::whereIn('test_order_id', $orders->pluck('id'))->with('processedBy')->get();
        $receiptNumber = $payments->first()->payment_id ?? $orderNumber;

        $pdf = Pdf::loadView('reports.receipt', [
            'orders' => $orders,
            'lab' => $lab,
            'totalPrice' => $totalPrice,
            'totalDiscount' => $totalDiscount,
            'totalPaid' => $totalPaid,
            'balance' => $balance,
            'patient' => $orders->first()->patient,
            'orderNumber' => $orderNumber,
            'receiptNumber' => $receiptNumber,
            'orderedAt' => $orders->first()->ordered_at,
            'payments' => $payments,
            'is_pdf' => true,
        ]);

        $patientName = Str::slug($orders->first()->patient->first_name . ' ' . $orders->first()->patient->last_name, '_');
        $safeOrderNumber = str_replace('/', '-', $orderNumber);
        return $pdf->download("Receipt_{$patientName}_{$safeOrderNumber}.pdf");
    }

    public function viewReceipt(string $orderNumber)
    {
        $this->authorize('orders.view');

        $orders = TestOrder::with(['patient.hmo', 'test', 'package', 'orderedBy', 'hospital', 'doctor'])
            ->where('order_number', $orderNumber)
            ->get();

        if ($orders->isEmpty()) {
            abort(404);
        }

        $lab = \App\Models\Lab::find($orders->first()->lab_id);
        $lab->logo_base64 = $this->imageToBase64($lab->logo_path);
        
        $totalPrice = $orders->sum('price');
        $totalDiscount = $orders->sum('discount');
        $totalPaid = $orders->sum('amount_paid');
        $balance = max(0, ($totalPrice - $totalDiscount) - $totalPaid);
        $payments = \App\Models\Payment::whereIn('test_order_id', $orders->pluck('id'))->with('processedBy')->get();
        $receiptNumber = $payments->first()->payment_id ?? $orderNumber;

        return view('reports.receipt', [
            'orders' => $orders,
            'lab' => $lab,
            'totalPrice' => $totalPrice,
            'totalDiscount' => $totalDiscount,
            'totalPaid' => $totalPaid,
            'balance' => $balance,
            'patient' => $orders->first()->patient,
            'orderNumber' => $orderNumber,
            'receiptNumber' => $receiptNumber,
            'orderedAt' => $orders->first()->ordered_at,
            'payments' => $payments,
            'is_pdf' => false,
        ]);
    }

    public function create()
    {
        $this->authorize('orders.create');
        // Patients/tests are searched on demand (patients.search / tests.search)
        // so create stays fast with 70k+ local SQLite rows.
        return Inertia::render('TestOrders/Create', [
            'patients' => [],
            'hospitals' => \App\Models\Hospital::where('is_active', true)->get(['id', 'name']),
            'doctors' => \App\Models\Doctor::where('is_active', true)->get(['id', 'name', 'hospital_id']),
            'tests' => [],
            'packages' => LabPackage::where('is_active', true)
                ->with(['items.test' => function ($q) {
                    $q->where('is_active', true)
                        ->where('is_group', false)
                        ->with(['hmoPrices', 'hospitalPrices'])
                        ->select([
                            'id',
                            'test_name',
                            'test_code',
                            'price_walk_in',
                            'price_hmo',
                            'price_doctor_referred',
                            'has_subtests',
                            'subtest_definitions',
                            'is_active',
                            'is_group',
                        ]);
                }])
                ->orderBy('name')
                ->get([
                    'id',
                    'code',
                    'name',
                    'description',
                    'price_walk_in',
                    'price_hmo',
                    'price_doctor_referred',
                ]),
            'hmos' => \App\Models\Hmo::where('is_active', true)->get(['id', 'name', 'type']),
            'classifications' => \App\Models\PatientClassification::all(['id', 'name']),
        ]);
    }

    public function store(StoreTestOrderRequest $request, LabPackageOrderService $packageOrderService)
    {
        $this->authorize('orders.create');
        $validated = $request->validated();
        $validated['sample_type'] = $request->input('sample_type');

        $patient = Patient::findOrFail($validated['patient_id']);
        $discountInput = $validated['discount'] ?? 0;
        $discountType = $validated['discount_type'] ?? 'amount';
        $patient_type = $validated['patient_type'] ?? $patient->patient_type;
        $hmo_id = $validated['hmo_id'] ?? $patient->hmo_id;
        $hospital_id = $validated['hospital_id'] ?? $patient->hospital_id;

        try {
            $plan = $packageOrderService->buildLines(
                $validated['test_ids'] ?? [],
                $validated['package_ids'] ?? [],
                $patient_type,
                $hmo_id ? (int) $hmo_id : null,
                $hospital_id ? (int) $hospital_id : null,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['test_ids' => $e->getMessage()])->withInput();
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $patient, $discountInput, $discountType, $request, $plan, $packageOrderService, $patient_type, $hmo_id) {
            // Acquire a pessimistic lock on the Lab record.
            // This forces any concurrent order creations for this lab to wait,
            // strictly serializing order number and sample ID generation, preventing
            // infinite loops and merged order batches!
            $lab = \App\Models\Lab::where('id', auth()->user()->lab_id)->lockForUpdate()->first();

            $totalPrice = $plan['total_price'];
            $lines = $plan['lines'];

            $totalDiscount = $discountType === 'percentage'
                ? ($totalPrice * $discountInput) / 100
                : $discountInput;

            $totalPayable = max(0, $totalPrice - $totalDiscount);
            $useWallet = $request->boolean('use_wallet', false);
            $walletUsed = $useWallet ? min((float) ($patient->wallet_balance ?? 0), $totalPayable) : 0;
            $remainingToPay = max(0, $totalPayable - $walletUsed);
            $cashPaid = (float) ($validated['amount_paid'] ?? 0);
            $excess = 0;

            if ($cashPaid > $remainingToPay) {
                $excess = $cashPaid - $remainingToPay;
                $paymentAmount = $remainingToPay;
            } else {
                $paymentAmount = $cashPaid;
            }

            // ONE order number for the entire batch
            $yearShort = date('y');
            $fullPrefix = $lab->order_prefix ? trim($lab->order_prefix) . '-' : '';

            // Safely determine max sequence for this year across all existing orders for this lab
            $recentOrders = TestOrder::where('order_number', 'LIKE', '%/' . $yearShort)
                ->where('lab_id', $lab->id)
                ->orderBy('id', 'desc')
                ->limit(100)
                ->get();

            $maxSeq = 0;
            foreach ($recentOrders as $ro) {
                $parts = explode('/', $ro->order_number);
                if (isset($parts[0]) && preg_match('/(\d+)$/', $parts[0], $m)) {
                    $seqVal = intval($m[1]);
                    if ($seqVal > $maxSeq) {
                        $maxSeq = $seqVal;
                    }
                }
            }

            $sequence = $maxSeq + 1;
            $batchOrderNumber = $fullPrefix . str_pad($sequence, 3, '0', STR_PAD_LEFT) . '/' . $yearShort;


            // Ensure uniqueness within the lab
            while (TestOrder::where('order_number', $batchOrderNumber)->where('lab_id', $lab->id)->exists()) {
                $sequence++;
                $batchOrderNumber = $fullPrefix . str_pad($sequence, 3, '0', STR_PAD_LEFT) . '/' . $yearShort;
            }

            if ($excess > 0) {
                $patient->increment('wallet_balance', $excess);
                \App\Models\PatientWalletTransaction::create([
                    'patient_id' => $patient->id,
                    'amount' => $excess,
                    'type' => 'deposit',
                    'order_number' => $batchOrderNumber,
                    'notes' => 'Excess payment from order ' . $batchOrderNumber,
                    'processed_by' => auth()->id(),
                    'lab_id' => auth()->user()->lab_id,
                ]);
            }

            if ($walletUsed > 0) {
                $patient->decrement('wallet_balance', $walletUsed);
                \App\Models\PatientWalletTransaction::create([
                    'patient_id' => $patient->id,
                    'amount' => -$walletUsed,
                    'type' => 'payment',
                    'order_number' => $batchOrderNumber,
                    'notes' => 'Wallet payment deduction for order ' . $batchOrderNumber,
                    'processed_by' => auth()->id(),
                    'lab_id' => auth()->user()->lab_id,
                ]);
            }

            // Create package sale headers first (payment allocation updated after line loop)
            $packageSales = [];
            foreach ($plan['packages'] as $packageId => $packagePlan) {
                $packageSales[$packageId] = $packageOrderService->createPackageSale(
                    $packagePlan['package'],
                    $patient->id,
                    $batchOrderNumber,
                    (float) $packagePlan['price'],
                    0,
                    0,
                    'pending',
                    (int) auth()->user()->lab_id,
                );
            }

            $remainingWallet = $walletUsed;
            $remainingCash = $paymentAmount;
            $createdOrders = 0;
            $packagePaidTotals = [];
            $packageDiscountTotals = [];

            foreach ($lines as $line) {
                $test = $line['test'];
                $price = (float) $line['price'];
                $package = $line['package'];
                $packageSale = $package ? ($packageSales[$package->id] ?? null) : null;

                $orderDiscount = $totalPrice > 0 ? round(($price / $totalPrice) * $totalDiscount, 2) : 0;
                $effectivePrice = max(0, $price - $orderDiscount);

                $walletPaymentForOrder = min($remainingWallet, $effectivePrice);
                $remainingWallet = max(0, $remainingWallet - $walletPaymentForOrder);

                $cashPaymentForOrder = min($remainingCash, max(0, $effectivePrice - $walletPaymentForOrder));
                $remainingCash = max(0, $remainingCash - $cashPaymentForOrder);

                $paymentForOrder = $walletPaymentForOrder + $cashPaymentForOrder;

                $paymentStatus = 'pending';
                if ($paymentForOrder >= $effectivePrice - 0.001) {
                    $paymentStatus = 'paid';
                } elseif ($paymentForOrder > 0) {
                    $paymentStatus = 'partial';
                }

                if ($package) {
                    $packagePaidTotals[$package->id] = ($packagePaidTotals[$package->id] ?? 0) + $paymentForOrder;
                    $packageDiscountTotals[$package->id] = ($packageDiscountTotals[$package->id] ?? 0) + $orderDiscount;
                }

                $subtestSelections = $validated['subtest_selections'] ?? [];
                $selectionsForThisTest = $subtestSelections[$test->id] ?? null;

                $serviceType = \App\Support\ServiceType::normalize(
                    $test->service_type
                        ?: \App\Support\ServiceType::inferFromLabels($test->department, $test->test_name)
                );

                $order = TestOrder::create([
                    'order_number' => $batchOrderNumber,
                    'patient_id' => $patient->id,
                    'patient_type' => $patient_type,
                    'hmo_id' => $patient_type === 'hmo' ? $hmo_id : null,
                    'test_id' => $test->id,
                    'package_id' => $package?->id,
                    'package_sale_id' => $packageSale?->id,
                    'service_type' => $serviceType,
                    'hospital_id' => $patient_type === 'referred' ? ($validated['hospital_id'] ?? null) : null,
                    'doctor_id' => $patient_type === 'referred' ? ($validated['doctor_id'] ?? null) : null,
                    'price' => $price,
                    'discount' => $orderDiscount,
                    'amount_paid' => $paymentForOrder,
                    'payment_status' => $paymentStatus,
                    'status' => 'pending',
                    'ordered_by' => auth()->id(),
                    'ordered_at' => now(),
                    'notes' => $validated['notes'] ?? null,
                    'lab_id' => auth()->user()->lab_id,
                    'sample_type' => $validated['sample_type'] ?? null,
                    'discount_type' => $discountType,
                    'selected_subtests' => $selectionsForThisTest,
                ]);

                // Imaging/ECG lines get a study record (lab keeps specimen path below).
                if ($serviceType !== \App\Support\ServiceType::LAB) {
                    \App\Models\DiagnosticStudy::create([
                        'lab_id' => auth()->user()->lab_id,
                        'patient_id' => $patient->id,
                        'test_order_id' => $order->id,
                        'accession_number' => 'ACC-' . now()->format('Ymd') . '-' . str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
                        'service_type' => $serviceType,
                        'modality' => \App\Support\ServiceType::modalityFor($serviceType, $test->department),
                        'priority' => 'routine',
                        'status' => 'scheduled',
                        'ordered_at' => now(),
                    ]);
                }

                if (!empty($validated['sample_type']) && $serviceType === \App\Support\ServiceType::LAB) {
                    $sample_created = false;
                    $sampleFullPrefix = $lab->sample_prefix ? trim($lab->sample_prefix) . '-' : 'SMP-';
                    $samplePattern = $sampleFullPrefix . now()->format('Ymd') . '-%';

                    // Because of the lockForUpdate() on the Lab, we are guaranteed exclusive access here!
                    $latestSpecimen = \App\Models\Specimen::withoutGlobalScopes()
                        ->where('sample_id', 'like', $samplePattern)
                        ->orderByDesc('id')
                        ->first();
                    
                    $count = 1;
                    if ($latestSpecimen) {
                        $parts = explode('-', $latestSpecimen->sample_id);
                        if (preg_match('/(\d+)$/', end($parts), $m)) {
                            $count = intval($m[1]) + 1;
                        }
                    }

                    while (!$sample_created) {
                        $sampleId = $sampleFullPrefix . now()->format('Ymd') . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);

                        try {
                            \App\Models\Specimen::create([
                                'sample_id' => $sampleId,
                                'test_order_id' => $order->id,
                                'sample_type' => $validated['sample_type'],
                                'collection_at' => now(),
                                'collected_by' => auth()->id(),
                                'status' => 'collected',
                                'lab_id' => auth()->user()->lab_id,
                            ]);
                            $sample_created = true;
                        } catch (\Illuminate\Database\QueryException $e) {
                            if ($e->errorInfo[1] == 1062) {
                                // Increment count rather than infinite loop
                                $count++;
                                continue;
                            }
                            throw $e;
                        }
                    }

                    $order->update(['status' => 'collected']);
                }

                if ($walletPaymentForOrder > 0) {
                    \App\Models\Payment::create([
                        'payment_id' => $this->generateUniquePaymentId(),
                        'test_order_id' => $order->id,
                        'amount_paid' => $walletPaymentForOrder,
                        'payment_method' => 'Wallet',
                        'payment_date' => now(),
                        'processed_by' => auth()->id(),
                        'notes' => 'Wallet payment deduction for ' . $batchOrderNumber,
                    ]);
                }

                if ($cashPaymentForOrder > 0) {
                    \App\Models\Payment::create([
                        'payment_id' => $this->generateUniquePaymentId(),
                        'test_order_id' => $order->id,
                        'amount_paid' => $cashPaymentForOrder,
                        'payment_method' => $validated['payment_method'],
                        'payment_date' => now(),
                        'processed_by' => auth()->id(),
                        'notes' => 'Initial payment for order ' . $batchOrderNumber,
                    ]);
                }
                $createdOrders++;
            }

            foreach ($packageSales as $packageId => $sale) {
                $pkgPrice = (float) $sale->price;
                $pkgDiscount = round($packageDiscountTotals[$packageId] ?? 0, 2);
                $pkgPaid = round($packagePaidTotals[$packageId] ?? 0, 2);
                $pkgEffective = max(0, $pkgPrice - $pkgDiscount);
                $pkgStatus = 'pending';
                if ($pkgPaid >= $pkgEffective - 0.001) {
                    $pkgStatus = 'paid';
                } elseif ($pkgPaid > 0) {
                    $pkgStatus = 'partial';
                }
                $sale->update([
                    'discount' => $pkgDiscount,
                    'amount_paid' => $pkgPaid,
                    'payment_status' => $pkgStatus,
                ]);
            }

            return redirect()->route('test-orders.index')
                ->with('success', "{$createdOrders} test(s) ordered under {$batchOrderNumber}.");
        });
    }

    public function updateStatus(Request $request, TestOrder $testOrder)
    {
        $this->authorize('orders.edit');
        $request->validate([
            'status' => 'required|in:pending,collected,processing,completed,cancelled',
        ]);

        $testOrder->update(['status' => $request->status]);

        return back()->with('success', 'Status updated successfully.');
    }

    public function updateBatchStatus(Request $request, string $orderNumber)
    {
        $this->authorize('orders.edit');
        $request->validate([
            'status' => 'required|in:pending,collected,processing,completed,cancelled',
        ]);

        TestOrder::where('order_number', $orderNumber)
            ->update(['status' => $request->status]);

        return back()->with('success', 'All tests marked as ' . $request->status);
    }

    public function edit(string $orderNumber)
    {
        $this->authorize('orders.edit');

        $orders = TestOrder::with(['patient', 'test'])
            ->where('order_number', $orderNumber)
            ->get();

        if ($orders->isEmpty()) abort(404);

        $firstOrder = $orders->first();
        $isPastDayOrder = $this->isPastDayOrder($orders);

        return Inertia::render('TestOrders/Edit', [
            'orderNumber' => $orderNumber,
            'isPastDayOrder' => $isPastDayOrder,
            'canAlterTests' => !$isPastDayOrder || $this->canAlterPastOrders(),
            'patient' => $firstOrder->patient,
            'orders' => $orders,
            'hospital' => $firstOrder->hospital,
            'doctor' => $firstOrder->doctor,
            'notes' => $firstOrder->notes,
            'sample_type' => $firstOrder->sample_type,
            'patients' => [],
            'hospitals' => \App\Models\Hospital::where('is_active', true)->get(['id', 'name']),
            'doctors' => \App\Models\Doctor::where('is_active', true)->get(['id', 'name', 'hospital_id']),
            'tests' => [],
            'hmos' => \App\Models\Hmo::where('is_active', true)->get(['id', 'name', 'type']),
        ]);
    }

    public function updateBatch(Request $request, string $orderNumber)
    {
        $this->authorize('orders.edit');

        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            'test_ids' => 'required|array',
            'test_ids.*' => 'exists:tests,id',
            'discount' => 'required|numeric|min:0',
            'discount_type' => 'required|in:amount,percentage',
            'amount_paid' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
            'hospital_id' => 'nullable|exists:hospitals,id',
            'doctor_id' => 'nullable|exists:doctors,id',
            'sample_type' => 'nullable|string',
            'subtest_selections' => 'nullable|array',
            'patient_type' => 'nullable|string',
            'hmo_id' => 'nullable|exists:hmos,id',
        ]);

        DB::transaction(function () use ($orderNumber, $validated, $request) {
            $existingOrders = TestOrder::where('order_number', $orderNumber)->get();
            $old_patient_id = $existingOrders->first()->patient_id;
            $new_patient_id = $validated['patient_id'];

            if ($old_patient_id != $new_patient_id) {
                if (!auth()->user()->hasPermission('orders.edit_patient')) {
                    abort(403, 'You do not have permission to change the patient of an existing order.');
                }
            }

            // Orders from previous day(s): adding/removing tests requires lab-admin granted permission.
            if ($this->isPastDayOrder($existingOrders) && !$this->canAlterPastOrders()) {
                $oldTestIds = $existingOrders->pluck('test_id')->map(fn($id) => (int) $id)->sort()->values()->all();
                $newTestIds = collect($validated['test_ids'])->map(fn($id) => (int) $id)->unique()->sort()->values()->all();
                if ($oldTestIds !== $newTestIds) {
                    abort(403, 'This order was placed on a previous day. Adding or removing tests requires permission from your lab admin.');
                }
            }
            
            // Delete existing orders and related records that are NOT being updated easily
            // Actually, we can update or delete/re-create. Delete/re-create is easier for batch management.
            foreach ($existingOrders as $order) {
                // If the test is NOT in the new list, we delete its results/specimens?
                // User said: "remove the test". So yes.
                if (!in_array($order->test_id, $validated['test_ids'])) {
                     \App\Models\Payment::where('test_order_id', $order->id)->get()->each->delete();
                     \App\Models\TestResult::where('test_order_id', $order->id)->get()->each->delete();
                     \App\Models\Specimen::where('test_order_id', $order->id)->get()->each->delete();
                     $order->delete();
                }
            }

            // Re-fetch existing tests after cleanup
            $remainingTestIds = TestOrder::where('order_number', $orderNumber)->pluck('test_id')->toArray();
            
            // Add new tests
            $newTestIds = array_diff($validated['test_ids'], $remainingTestIds);
            
            // Recalculate everything or just re-create everything? 
            // Re-creating is safer but loses IDs. Let's just update common fields for all and create new ones.
            
            // Update common fields for all remaining orders in this batch
            TestOrder::where('order_number', $orderNumber)->update([
                'patient_id' => $new_patient_id,
                'patient_type' => $validated['patient_type'] ?? null,
                'hmo_id' => $validated['hmo_id'] ?? null,
                'hospital_id' => $validated['hospital_id'],
                'doctor_id' => $validated['doctor_id'],
                'notes' => $validated['notes'],
                'sample_type' => $validated['sample_type'],
            ]);

            // Handling price recalculation for the WHOLE batch is tricky if we delete/re-create some.
            // Let's just re-create all TestOrder records to ensure price/discount distribution is correct
            // BUT preserve results and specimens?
            
            // Better approach:
            // 1. Get all tests info
            $allTests = Test::whereIn('id', $validated['test_ids'])->get();
            $patient = Patient::findOrFail($new_patient_id);
            $totalPrice = 0;
            $prices = [];

            foreach ($allTests as $test) {
                $patient_type = $validated['patient_type'] ?? $patient->patient_type;
                $hmo_id = $validated['hmo_id'] ?? $patient->hmo_id;
                $hospital_id = $validated['hospital_id'] ?? null;

                $price = $test->price_walk_in;
                if ($patient_type === 'hmo' && $hmo_id) {
                    $hmoPrice = \App\Models\TestHmoPrice::where('test_id', $test->id)->where('hmo_id', $hmo_id)->first();
                    $price = $hmoPrice ? $hmoPrice->price : ($test->price_hmo ?: $test->price_walk_in);
                } elseif ($patient_type === 'referred' && $hospital_id) {
                    $hospitalPrice = \App\Models\TestHospitalPrice::where('test_id', $test->id)->where('hospital_id', $hospital_id)->first();
                    $price = $hospitalPrice ? $hospitalPrice->price : ($test->price_doctor_referred ?: $test->price_walk_in);
                }
                $prices[$test->id] = $price;
                $totalPrice += $price;
            }

            $firstPayment = \App\Models\Payment::whereIn('test_order_id', $existingOrders->pluck('id'))->first();
            $paymentMethod = $firstPayment ? $firstPayment->payment_method : 'Cash';
            \App\Models\Payment::whereIn('test_order_id', $existingOrders->pluck('id'))->get()->each->delete();

            $discountInput = $validated['discount'] ?? 0;
            $discountType = $validated['discount_type'] ?? 'amount';
            $totalDiscount = $discountType === 'percentage'
                ? ($totalPrice * $discountInput) / 100
                : $discountInput;

            // Revert old wallet transactions for this order to prevent double-deduction
            $oldWalletTx = \App\Models\PatientWalletTransaction::where('order_number', $orderNumber)->get();
            foreach ($oldWalletTx as $tx) {
                $txPatient = Patient::find($tx->patient_id);
                if ($txPatient) {
                    if ($tx->type === 'payment') {
                        $txPatient->increment('wallet_balance', abs($tx->amount));
                    } elseif ($tx->type === 'deposit') {
                        $txPatient->decrement('wallet_balance', abs($tx->amount));
                    }
                }
                $tx->delete();
            }
            $patient->refresh();

            $totalPayable = max(0, $totalPrice - $totalDiscount);
            $useWallet = $request->boolean('use_wallet', false);
            $walletUsed = $useWallet ? min((float) ($patient->wallet_balance ?? 0), $totalPayable) : 0;
            $remainingToPay = max(0, $totalPayable - $walletUsed);
            $cashPaid = (float) ($validated['amount_paid'] ?? 0);
            $excess = 0;

            if ($cashPaid > $remainingToPay) {
                $excess = $cashPaid - $remainingToPay;
                $paymentAmount = $remainingToPay;
            } else {
                $paymentAmount = $cashPaid;
            }

            if ($excess > 0) {
                $patient->increment('wallet_balance', $excess);
                \App\Models\PatientWalletTransaction::create([
                    'patient_id' => $patient->id,
                    'amount' => $excess,
                    'type' => 'deposit',
                    'order_number' => $orderNumber,
                    'notes' => 'Excess payment from order update ' . $orderNumber,
                    'processed_by' => auth()->id(),
                    'lab_id' => auth()->user()->lab_id,
                ]);
            }

            if ($walletUsed > 0) {
                $patient->decrement('wallet_balance', $walletUsed);
                \App\Models\PatientWalletTransaction::create([
                    'patient_id' => $patient->id,
                    'amount' => -$walletUsed,
                    'type' => 'payment',
                    'order_number' => $orderNumber,
                    'notes' => 'Wallet payment deduction for order update ' . $orderNumber,
                    'processed_by' => auth()->id(),
                    'lab_id' => auth()->user()->lab_id,
                ]);
            }

            $remainingWallet = $walletUsed;
            $remainingCash = $paymentAmount;

            // Loop through each test and update or create
            foreach ($validated['test_ids'] as $testId) {
                $orderPrice = $prices[$testId];
                $orderDiscount = $totalPrice > 0 ? round(($orderPrice / $totalPrice) * $totalDiscount, 2) : 0;
                $effectivePrice = max(0, $orderPrice - $orderDiscount);

                $walletPaymentForOrder = min($remainingWallet, $effectivePrice);
                $remainingWallet = max(0, $remainingWallet - $walletPaymentForOrder);

                $cashPaymentForOrder = min($remainingCash, max(0, $effectivePrice - $walletPaymentForOrder));
                $remainingCash = max(0, $remainingCash - $cashPaymentForOrder);

                $paymentForOrder = $walletPaymentForOrder + $cashPaymentForOrder;

                $paymentStatus = 'pending';
                if ($paymentForOrder >= $effectivePrice - 0.001) {
                    $paymentStatus = 'paid';
                } elseif ($paymentForOrder > 0) {
                    $paymentStatus = 'partial';
                }

                $existingOrder = TestOrder::where([
                    'order_number' => $orderNumber,
                    'test_id' => $testId,
                    'patient_id' => $new_patient_id
                ])->first();

                $orderPatientType = $validated['patient_type'] ?? null;
                $orderData = [
                    'patient_type' => $orderPatientType,
                    'hmo_id' => $orderPatientType === 'hmo' ? ($validated['hmo_id'] ?? null) : null,
                    'hospital_id' => $orderPatientType === 'referred' ? ($validated['hospital_id'] ?? null) : null,
                    'doctor_id' => $orderPatientType === 'referred' ? ($validated['doctor_id'] ?? null) : null,
                    'price' => $orderPrice,
                    'discount' => $orderDiscount,
                    'amount_paid' => $paymentForOrder,
                    'payment_status' => $paymentStatus,
                    'notes' => $validated['notes'],
                    'sample_type' => $validated['sample_type'],
                    'discount_type' => $validated['discount_type'],
                    'selected_subtests' => isset($validated['subtest_selections'][$testId]) ? $validated['subtest_selections'][$testId] : null,
                    'lab_id' => auth()->user()->lab_id
                ];

                if ($existingOrder) {
                    $existingOrder->update($orderData);
                    $targetOrderId = $existingOrder->id;
                } else {
                    $newOrder = TestOrder::create(array_merge([
                        'order_number' => $orderNumber,
                        'test_id' => $testId,
                        'patient_id' => $new_patient_id,
                        'ordered_by' => auth()->id(),
                        'ordered_at' => now(),
                        'status' => 'pending'
                    ], $orderData));
                    $targetOrderId = $newOrder->id;
                }

                if ($walletPaymentForOrder > 0) {
                    \App\Models\Payment::create([
                        'payment_id' => $this->generateUniquePaymentId(),
                        'test_order_id' => $targetOrderId,
                        'amount_paid' => $walletPaymentForOrder,
                        'payment_method' => 'Wallet',
                        'payment_date' => now(),
                        'processed_by' => auth()->id(),
                        'notes' => 'Wallet payment deduction for ' . $orderNumber,
                    ]);
                }

                if ($cashPaymentForOrder > 0) {
                    \App\Models\Payment::create([
                        'payment_id' => $this->generateUniquePaymentId(),
                        'test_order_id' => $targetOrderId,
                        'amount_paid' => $cashPaymentForOrder,
                        'payment_method' => $paymentMethod,
                        'payment_date' => now(),
                        'processed_by' => auth()->id(),
                        'notes' => 'Payment updated during order edit for ' . $orderNumber,
                    ]);
                }
            }
        });

        return redirect()->route('test-orders.show-batch', $orderNumber)
            ->with('success', 'Order updated successfully.');
    }

    public function update(UpdateTestOrderRequest $request, TestOrder $testOrder)
    {
        $this->authorize('orders.edit');

        $testOrder->update($request->validated());

        return redirect()->route('test-orders.index')
            ->with('success', 'Order updated successfully.');
    }

    public function destroy(TestOrder $testOrder)
    {
        $this->authorize('orders.delete');

        if ($this->isPastDayOrder(collect([$testOrder])) && !$this->canAlterPastOrders()) {
            abort(403, 'This order was placed on a previous day. Removing tests requires permission from your lab admin.');
        }

        $testOrder->delete();

        return redirect()->route('test-orders.index')
            ->with('success', 'Order deleted successfully.');
    }

    public function destroyBatch(string $orderNumber)
    {
        $this->authorize('orders.delete');


        $pastCheck = TestOrder::where('order_number', $orderNumber)->get(['id', 'ordered_at', 'created_at']);
        if ($this->isPastDayOrder($pastCheck) && !$this->canAlterPastOrders()) {
            abort(403, 'This order was placed on a previous day. Deleting it requires permission from your lab admin.');
        }

        DB::transaction(function () use ($orderNumber) {
            $orders = TestOrder::where('order_number', $orderNumber)->get();

            // Revert wallet transactions for this order
            $oldWalletTx = \App\Models\PatientWalletTransaction::where('order_number', $orderNumber)->get();
            foreach ($oldWalletTx as $tx) {
                $txPatient = Patient::find($tx->patient_id);
                if ($txPatient) {
                    if ($tx->type === 'payment') {
                        $txPatient->increment('wallet_balance', abs($tx->amount));
                    } elseif ($tx->type === 'deposit') {
                        $txPatient->decrement('wallet_balance', abs($tx->amount));
                    }
                }
                $tx->delete();
            }

            foreach ($orders as $order) {
                // Delete related payments
                \App\Models\Payment::where('test_order_id', $order->id)->get()->each->delete();
                \App\Models\TestResult::where('test_order_id', $order->id)->get()->each->delete();
                \App\Models\Specimen::where('test_order_id', $order->id)->get()->each->delete();

                $order->delete();
            }
        });

        return redirect()->route('test-orders.index')
            ->with('success', 'Entire order ' . $orderNumber . ' has been deleted.');
    }

    /**
     * An order batch is "past-day" if it was placed before the start of today.
     */
    private function isPastDayOrder($orders): bool
    {
        $placedAt = $orders->map(fn($o) => $o->ordered_at ?? $o->created_at)->filter()->min();
        if (!$placedAt) {
            return false;
        }
        return \Illuminate\Support\Carbon::parse($placedAt)->lt(now()->startOfDay());
    }

    /**
     * Editing previous-day test composition is explicitly granular.
     */
    private function canAlterPastOrders(): bool
    {
        $user = auth()->user();
        return (bool) ($user && $user->hasPermission('orders.alter_past'));
    }
}
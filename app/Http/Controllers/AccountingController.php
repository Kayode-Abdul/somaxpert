<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\TestOrder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\DB;
use App\Models\Patient;
use App\Models\Hmo;
use App\Models\Hospital;
use App\Models\Doctor;
use Illuminate\Support\Str;
use App\Traits\HandlesImages;

class AccountingController extends Controller
{
    use HandlesImages;

    /**
     * Generate a unique payment ID with collision retry.
     */
    private function generateUniquePaymentId(): string
    {
        do {
            $id = 'PAY-' . strtoupper(Str::random(12));
        } while (Payment::withTrashed()->where('payment_id', $id)->exists());

        return $id;
    }

    public function index(Request $request): Response
    {
        $this->authorize('accounting.view');

        $labId = auth()->user()->lab_id;
        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());

        $paymentStatus = $request->get('payment_status', 'All');

        // 1. Unified Income Query
        // We aggregate amount_paid from the test_orders to identify sources
        $query = DB::table('test_orders')
            ->leftJoin('hospitals', 'test_orders.hospital_id', '=', 'hospitals.id')
            ->leftJoin('doctors', 'test_orders.doctor_id', '=', 'doctors.id')
            ->join('patients', 'test_orders.patient_id', '=', 'patients.id')
            ->leftJoin('hmos', DB::raw('COALESCE(test_orders.hmo_id, patients.hmo_id)'), '=', 'hmos.id')
            ->whereNull('test_orders.deleted_at')
            ->where('test_orders.lab_id', $labId)
            ->whereBetween('test_orders.ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($paymentStatus === 'No Payment') {
            $query->where('test_orders.amount_paid', '=', 0);
        } elseif ($paymentStatus === 'Part Payment') {
            $query->where('test_orders.amount_paid', '>', 0)
                  ->whereRaw('test_orders.amount_paid < (test_orders.price - test_orders.discount)');
        } elseif ($paymentStatus === 'Full Payment') {
            $query->whereRaw('test_orders.amount_paid >= (test_orders.price - test_orders.discount)');
        }

        $incomeData = $query->select([
                DB::raw('SUM(test_orders.amount_paid) as total_amount'),
                DB::raw("CASE 
                    WHEN test_orders.patient_type = 'referred' AND test_orders.hospital_id IS NOT NULL THEN 'Hospital'
                    WHEN test_orders.patient_type = 'referred' AND test_orders.doctor_id IS NOT NULL THEN 'Doctor'
                    WHEN test_orders.patient_type = 'hmo' AND test_orders.hmo_id IS NOT NULL THEN 'HMO'
                    WHEN test_orders.patient_type = 'walk-in' THEN 'Walk-in'
                    WHEN test_orders.hospital_id IS NOT NULL THEN 'Hospital'
                    WHEN test_orders.doctor_id IS NOT NULL THEN 'Doctor'
                    WHEN patients.hmo_id IS NOT NULL THEN 'HMO'
                    ELSE 'Walk-in'
                END as source_type"),
                DB::raw("CASE 
                    WHEN test_orders.patient_type = 'referred' AND test_orders.hospital_id IS NOT NULL THEN COALESCE(hospitals.name, 'Unknown Hospital')
                    WHEN test_orders.patient_type = 'referred' AND test_orders.doctor_id IS NOT NULL THEN COALESCE(doctors.name, 'Unknown Doctor')
                    WHEN test_orders.patient_type = 'hmo' AND test_orders.hmo_id IS NOT NULL THEN COALESCE(hmos.name, 'Unknown HMO')
                    WHEN test_orders.patient_type = 'walk-in' THEN 'Direct Customer'
                    WHEN test_orders.hospital_id IS NOT NULL THEN COALESCE(hospitals.name, 'Unknown Hospital')
                    WHEN test_orders.doctor_id IS NOT NULL THEN COALESCE(doctors.name, 'Unknown Doctor')
                    WHEN patients.hmo_id IS NOT NULL THEN COALESCE(hmos.name, 'Unknown HMO')
                    ELSE 'Direct Customer'
                END as source_name")
            ])
            ->groupBy('source_type', 'source_name')
            ->orderBy('source_name', 'asc')
            ->paginate(10)->withQueryString();

        // 2. Expenses Query
        $expenses = Expense::with('creator')
            ->where('lab_id', $labId)
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->orderBy('entry_date', 'desc')
            ->paginate(10)->withQueryString();

        $expenseCategories = Expense::where('lab_id', $labId)
            ->distinct()
            ->pluck('category')
            ->toArray();
        
        $defaultCategories = ['Reagents', 'Equipment', 'Salaries', 'Utilities', 'Rent', 'Consumables', 'Marketing', 'Repairs', 'Other'];
        $allCategories = array_values(array_unique(array_merge($defaultCategories, $expenseCategories)));

        // Calculation for total attributes
        $totalIncome = $incomeData->sum('total_amount') ?? DB::table('payments')
            ->where('lab_id', $labId)
            ->whereNull('deleted_at')
            ->whereBetween('payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->sum('amount_paid');
            
        $totalExpenses = DB::table('expenses')
            ->where('lab_id', $labId)
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->sum('amount');


        // 3. Billing Totals (from test_orders)
        $billingStats = TestOrder::where('lab_id', $labId)
            ->whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->selectRaw('SUM(price - discount) as total_billed')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->first();

        $totalBilled = $billingStats->total_billed ?? 0;
        $outstanding = max(0, $totalBilled - ($billingStats->total_paid ?? 0));

        $outstandingOrders = TestOrder::with(['patient', 'hospital', 'doctor'])
            ->select('order_number', 'patient_id', 'hospital_id', 'doctor_id')
            ->selectRaw('MAX(ordered_at) as ordered_at')
            ->selectRaw('SUM(price) as total_price')
            ->selectRaw('SUM(discount) as total_discount')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->where('lab_id', $labId)
            ->whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->groupBy('order_number', 'patient_id', 'hospital_id', 'doctor_id')
            ->havingRaw('SUM(price - discount) > SUM(amount_paid)')
            ->orderBy('ordered_at', 'desc')
            ->paginate(10, ['*'], 'outstanding_page')->withQueryString();

        $orderNumbers = $outstandingOrders->pluck('order_number');
        $batchTests = TestOrder::with('test')->whereIn('order_number', $orderNumbers)->get()->groupBy('order_number');
        
        $outstandingOrders->getCollection()->transform(function ($order) use ($batchTests) {
            $order->tests = $batchTests->get($order->order_number, collect([]))->map(fn($o) => $o->test);
            return $order;
        });

        return Inertia::render('Accounting/Index', [
            'incomeSources' => $incomeData,
            'expenses' => $expenses,
            'outstandingOrders' => $outstandingOrders,
            'totalIncome' => $totalIncome,
            'totalExpenses' => $totalExpenses,
            'totalBilled' => $totalBilled,
            'outstanding' => $outstanding,
            'totalBalance' => $totalIncome - $totalExpenses,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'payment_status' => $paymentStatus,
            ],
            'expenseCategories' => $allCategories,
            'doctors' => Doctor::where('lab_id', $labId)->where('is_active', true)->get(['id', 'name']),
        ]);
    }

    public function storeExpense(Request $request)
    {
        $this->authorize('expenses.manage');

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'category' => 'required|string|max:255',
            'description' => 'required|string|max:500',
            'entry_date' => 'required|date',
        ]);

        Expense::create([
            ...$validated,
            'lab_id' => auth()->user()->lab_id,
            'created_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'Expense recorded successfully.');
    }

    public function exportSourcePdf(Request $request)
    {
        $this->authorize('accounting.view');
        $labId = auth()->user()->lab_id;
        $sourceType = $request->source_type;
        $sourceName = $request->source_name;
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        $paymentStatus = $request->get('payment_status', 'All');

        $query = TestOrder::where('test_orders.lab_id', $labId)
            ->join('patients', 'test_orders.patient_id', '=', 'patients.id')
            ->leftJoin('hospitals', 'test_orders.hospital_id', '=', 'hospitals.id')
            ->leftJoin('doctors', 'test_orders.doctor_id', '=', 'doctors.id')
            ->leftJoin('hmos', DB::raw('COALESCE(test_orders.hmo_id, patients.hmo_id)'), '=', 'hmos.id')
            ->select('test_orders.*')
            ->with(['patient', 'test', 'hospital', 'doctor'])
            ->whereBetween('test_orders.ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($paymentStatus === 'No Payment') {
            $query->where('test_orders.amount_paid', '=', 0);
        } elseif ($paymentStatus === 'Part Payment') {
            $query->where('test_orders.amount_paid', '>', 0)
                  ->whereRaw('test_orders.amount_paid < (test_orders.price - test_orders.discount)');
        } elseif ($paymentStatus === 'Full Payment') {
            $query->whereRaw('test_orders.amount_paid >= (test_orders.price - test_orders.discount)');
        }

        if ($sourceType === 'Hospital') {
            $query->where('hospitals.name', $sourceName);
        } elseif ($sourceType === 'Doctor') {
            $query->where('doctors.name', $sourceName);
        } elseif ($sourceType === 'HMO') {
            $query->where('hmos.name', $sourceName);
        } else {
            $query->where('test_orders.patient_type', 'walk-in');
        }

        $orders = $query->distinct('test_orders.id')->get();

        foreach ($orders as $order) {
            $order->period_payments = DB::table('payments')
                ->where('test_order_id', $order->id)
                ->whereNull('deleted_at')
                ->whereBetween('payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
                ->sum('amount_paid');
        }

        $lab = auth()->user()->lab;
        
        // Use trait for images if available or use manual base64 conversion
        if (method_exists($this, 'imageToBase64')) {
            $lab->header_base64 = $this->imageToBase64($lab->header_image_path);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reports.accounting_source', [
            'orders' => $orders,
            'lab' => $lab,
            'sourceName' => $sourceName,
            'sourceType' => $sourceType,
            'startDate' => $startDate,
            'endDate' => $endDate
        ]);

        $filename = Str::slug($sourceName . '_analysis', '_') . '.pdf';
        return $pdf->download($filename);
    }

    public function getSourcePatients(Request $request)
    {
        $this->authorize('accounting.view');
        $labId = auth()->user()->lab_id;
        $sourceType = $request->source_type;
        $sourceName = $request->source_name;
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        $paymentStatus = $request->get('payment_status', 'All');

        $query = TestOrder::where('test_orders.lab_id', $labId)
            ->join('patients', 'test_orders.patient_id', '=', 'patients.id')
            ->leftJoin('hospitals', 'test_orders.hospital_id', '=', 'hospitals.id')
            ->leftJoin('doctors', 'test_orders.doctor_id', '=', 'doctors.id')
            ->leftJoin('hmos', DB::raw('COALESCE(test_orders.hmo_id, patients.hmo_id)'), '=', 'hmos.id')
            ->select('test_orders.*')
            ->with(['patient', 'test', 'hospital', 'doctor'])
            ->whereBetween('test_orders.ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($paymentStatus === 'No Payment') {
            $query->where('test_orders.amount_paid', '=', 0);
        } elseif ($paymentStatus === 'Part Payment') {
            $query->where('test_orders.amount_paid', '>', 0)
                  ->whereRaw('test_orders.amount_paid < (test_orders.price - test_orders.discount)');
        } elseif ($paymentStatus === 'Full Payment') {
            $query->whereRaw('test_orders.amount_paid >= (test_orders.price - test_orders.discount)');
        }

        if ($sourceType === 'Hospital') {
            $query->where(function($q) use ($sourceName) {
                $q->where('hospitals.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'referred')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } elseif ($sourceType === 'Doctor') {
            $query->where(function($q) use ($sourceName) {
                $q->where('doctors.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'referred')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } elseif ($sourceType === 'HMO') {
            $query->where(function($q) use ($sourceName) {
                $q->where('hmos.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'hmo')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } else {
            // Walk-in
            $query->where(function($q) {
                $q->where('test_orders.patient_type', 'walk-in')
                  ->orWhere(function($q2) {
                      $q2->whereNull('test_orders.patient_type')
                         ->whereNull('test_orders.hospital_id')
                         ->whereNull('test_orders.doctor_id')
                         ->whereNull('patients.hmo_id');
                  });
            });
        }

        $orders = $query->distinct('test_orders.id')->get();

        // Add period-specific payment amount to each order for the UI to show why it matches
        foreach ($orders as $order) {
            $order->period_payments = DB::table('payments')
                ->where('test_order_id', $order->id)
                ->whereNull('deleted_at')
                ->whereBetween('payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
                ->sum('amount_paid');
        }

        return response()->json($orders);
    }

    public function batchPaySource(Request $request)
    {
        $this->authorize('billing.manage');
        
        $validated = $request->validate([
            'source_type' => 'required|string',
            'source_name' => 'required|string',
            'payment_method' => 'required|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'fixed_amount' => 'nullable|numeric', // If user wants to pay a specific amount (not used yet but good for future)
        ]);

        $labId = auth()->user()->lab_id;
        $sourceType = $validated['source_type'];
        $sourceName = $validated['source_name'];

        $query = TestOrder::where('test_orders.lab_id', $labId)
            ->join('patients', 'test_orders.patient_id', '=', 'patients.id')
            ->leftJoin('hospitals', 'test_orders.hospital_id', '=', 'hospitals.id')
            ->leftJoin('doctors', 'test_orders.doctor_id', '=', 'doctors.id')
            ->leftJoin('hmos', DB::raw('COALESCE(test_orders.hmo_id, patients.hmo_id)'), '=', 'hmos.id')
            ->select('test_orders.*')
            ->whereRaw('test_orders.price - test_orders.discount > test_orders.amount_paid');

        if ($validated['start_date'] && $validated['end_date']) {
            $query->whereBetween('test_orders.ordered_at', [$validated['start_date'] . ' 00:00:00', $validated['end_date'] . ' 23:59:59']);
        }

        if ($sourceType === 'Hospital') {
            $query->where(function($q) use ($sourceName) {
                $q->where('hospitals.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'referred')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } elseif ($sourceType === 'Doctor') {
            $query->where(function($q) use ($sourceName) {
                $q->where('doctors.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'referred')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } elseif ($sourceType === 'HMO') {
            $query->where(function($q) use ($sourceName) {
                $q->where('hmos.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'hmo')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } else {
            // Walk-in
            $query->where(function($q) {
                $q->where('test_orders.patient_type', 'walk-in')
                  ->orWhere(function($q2) {
                      $q2->whereNull('test_orders.patient_type')
                         ->whereNull('test_orders.hospital_id')
                         ->whereNull('test_orders.doctor_id')
                         ->whereNull('patients.hmo_id');
                  });
            });
        }

        $orders = $query->orderBy('test_orders.ordered_at', 'asc')->get();
        $count = 0;
        $fixedAmount = $validated['fixed_amount'] ?? null;
        $remainingAmount = $fixedAmount ? (float)$fixedAmount : INF;

        DB::transaction(function () use ($orders, $validated, &$count, $labId, &$remainingAmount) {
            foreach ($orders as $order) {
                if ($remainingAmount <= 0) break;

                $balance = $order->price - $order->discount - $order->amount_paid;
                if ($balance <= 0) continue;

                $paymentForOrder = min($balance, $remainingAmount);
                $remainingAmount -= $paymentForOrder;

                $order->update([
                    'amount_paid' => $order->amount_paid + $paymentForOrder,
                    'payment_status' => ($order->amount_paid + $paymentForOrder) >= ($order->price - $order->discount) ? 'paid' : 'partial',
                ]);

                Payment::create([
                    'test_order_id' => $order->id,
                    'amount_paid' => $paymentForOrder,
                    'payment_method' => $validated['payment_method'],
                    'payment_date' => now(),
                    'notes' => 'Bulk/Part payment for ' . $validated['source_name'],
                    'payment_id' => $this->generateUniquePaymentId(),
                    'processed_by' => auth()->id(),
                    'lab_id' => $labId,
                ]);
                $count++;
            }
        });

        $message = "Processed payments for {$count} orders from {$sourceName}.";
        if ($fixedAmount) {
            $message .= " Applied ₦" . number_format($fixedAmount, 2);
        }
        return back()->with('success', $message);
    }

    public function batchDiscountSource(Request $request)
    {
        $this->authorize('billing.manage');
        
        $validated = $request->validate([
            'source_type' => 'required|string',
            'source_name' => 'required|string',
            'discount_percentage' => 'required|numeric|min:0.01|max:100',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
        ]);

        $labId = auth()->user()->lab_id;
        $sourceType = $validated['source_type'];
        $sourceName = $validated['source_name'];

        $query = TestOrder::where('test_orders.lab_id', $labId)
            ->join('patients', 'test_orders.patient_id', '=', 'patients.id')
            ->leftJoin('hospitals', 'test_orders.hospital_id', '=', 'hospitals.id')
            ->leftJoin('doctors', 'test_orders.doctor_id', '=', 'doctors.id')
            ->leftJoin('hmos', DB::raw('COALESCE(test_orders.hmo_id, patients.hmo_id)'), '=', 'hmos.id')
            ->select('test_orders.*')
            ->whereRaw('test_orders.price - test_orders.discount > test_orders.amount_paid');

        if ($validated['start_date'] && $validated['end_date']) {
            $query->whereBetween('test_orders.ordered_at', [$validated['start_date'] . ' 00:00:00', $validated['end_date'] . ' 23:59:59']);
        }

        if ($sourceType === 'Hospital') {
            $query->where(function($q) use ($sourceName) {
                $q->where('hospitals.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'referred')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } elseif ($sourceType === 'Doctor') {
            $query->where(function($q) use ($sourceName) {
                $q->where('doctors.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'referred')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } elseif ($sourceType === 'HMO') {
            $query->where(function($q) use ($sourceName) {
                $q->where('hmos.name', $sourceName)
                  ->where(function($q2) {
                      $q2->where('test_orders.patient_type', 'hmo')
                         ->orWhereNull('test_orders.patient_type');
                  });
            });
        } else {
            // Walk-in
            $query->where(function($q) {
                $q->where('test_orders.patient_type', 'walk-in')
                  ->orWhere(function($q2) {
                      $q2->whereNull('test_orders.patient_type')
                         ->whereNull('test_orders.hospital_id')
                         ->whereNull('test_orders.doctor_id')
                         ->whereNull('patients.hmo_id');
                  });
            });
        }

        $orders = $query->orderBy('test_orders.ordered_at', 'asc')->get();
        $count = 0;
        $percentage = $validated['discount_percentage'] / 100;

        DB::transaction(function () use ($orders, $percentage, &$count) {
            foreach ($orders as $order) {
                $newDiscount = $order->price * $percentage;
                
                $order->update([
                    'discount' => $newDiscount,
                    'payment_status' => $order->amount_paid >= ($order->price - $newDiscount) ? 'paid' : ($order->amount_paid > 0 ? 'partial' : 'unpaid'),
                ]);
                $count++;
            }
        });

        return back()->with('success', "Applied {$validated['discount_percentage']}% discount to {$count} unpaid/partially paid orders from {$sourceName}.");
    }

    public function destroyExpense(Expense $expense)
    {
        $this->authorize('expenses.manage');

        $expense->delete();

        return redirect()->back()->with('success', 'Expense record deleted successfully.');
    }
}

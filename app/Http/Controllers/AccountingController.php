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
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if (empty($startDate) || !strtotime($startDate)) {
            $startDate = now()->startOfMonth()->toDateString();
        }
        if (empty($endDate) || !strtotime($endDate)) {
            $endDate = now()->toDateString();
        }
        if ($startDate > $endDate) {
            $temp = $startDate;
            $startDate = $endDate;
            $endDate = $temp;
        }

        $paymentStatus = $request->get('payment_status', 'All');

        // 1. Unified Income Query based on actual payments in the period
        $query = DB::table('payments')
            ->join('test_orders', 'payments.test_order_id', '=', 'test_orders.id')
            ->leftJoin('hospitals', 'test_orders.hospital_id', '=', 'hospitals.id')
            ->leftJoin('doctors', 'test_orders.doctor_id', '=', 'doctors.id')
            ->join('patients', 'test_orders.patient_id', '=', 'patients.id')
            ->leftJoin('hmos', DB::raw('COALESCE(test_orders.hmo_id, patients.hmo_id)'), '=', 'hmos.id')
            ->whereNull('payments.deleted_at')
            ->whereNull('test_orders.deleted_at')
            ->where('payments.lab_id', $labId)
            ->whereBetween('payments.payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($paymentStatus === 'No Payment') {
            $query->where('test_orders.amount_paid', '=', 0);
        } elseif ($paymentStatus === 'Part Payment') {
            $query->where('test_orders.amount_paid', '>', 0)
                  ->whereRaw('test_orders.amount_paid < (test_orders.price - COALESCE(test_orders.discount, 0))');
        } elseif ($paymentStatus === 'Full Payment') {
            $query->whereRaw('test_orders.amount_paid >= (test_orders.price - COALESCE(test_orders.discount, 0))');
        }

        $incomeData = $query->select([
                DB::raw('SUM(payments.amount_paid) as total_amount'),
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

        // 2. Expenses Query with dedicated search and date range filters
        $expenseSearch = $request->get('expense_search');
        $expenseStartDate = $request->input('expense_start_date');
        $expenseEndDate = $request->input('expense_end_date');

        if (empty($expenseStartDate) || !strtotime($expenseStartDate)) {
            $expenseStartDate = $startDate;
        }
        if (empty($expenseEndDate) || !strtotime($expenseEndDate)) {
            $expenseEndDate = $endDate;
        }
        if ($expenseStartDate > $expenseEndDate) {
            $temp = $expenseStartDate;
            $expenseStartDate = $expenseEndDate;
            $expenseEndDate = $temp;
        }

        $expensesQuery = Expense::with('creator')
            ->where('lab_id', $labId)
            ->whereBetween('entry_date', [$expenseStartDate, $expenseEndDate]);

        if (!empty($expenseSearch)) {
            $expensesQuery->where(function ($q) use ($expenseSearch) {
                $q->where('category', 'like', '%' . $expenseSearch . '%')
                  ->orWhere('description', 'like', '%' . $expenseSearch . '%')
                  ->orWhereHas('creator', function ($q2) use ($expenseSearch) {
                      $q2->where('first_name', 'like', '%' . $expenseSearch . '%')
                         ->orWhere('last_name', 'like', '%' . $expenseSearch . '%');
                  });
            });
        }

        $expenses = $expensesQuery->orderBy('entry_date', 'desc')
            ->paginate(10, ['*'], 'expenses_page')
            ->withQueryString();

        $expensesByCategory = DB::table('expenses')
            ->where('lab_id', $labId)
            ->whereNull('deleted_at')
            ->whereBetween('entry_date', [$expenseStartDate, $expenseEndDate])
            ->select('category', DB::raw('SUM(amount) as total_amount'))
            ->groupBy('category')
            ->orderByDesc('total_amount')
            ->get();

        $expenseCategories = Expense::where('lab_id', $labId)
            ->distinct()
            ->pluck('category')
            ->toArray();
        
        $allCategories = array_values($expenseCategories);

        // Calculation for total attributes
        $totalIncome = DB::table('payments')
            ->where('lab_id', $labId)
            ->whereNull('deleted_at')
            ->whereBetween('payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->sum('amount_paid') ?? 0;
            
        $totalExpenses = DB::table('expenses')
            ->where('lab_id', $labId)
            ->whereNull('deleted_at')
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->sum('amount') ?? 0;


        // 3. Billing Totals (from test_orders)
        $billingStats = TestOrder::where('lab_id', $labId)
            ->whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->selectRaw('SUM(price) as gross_billed')
            ->selectRaw('SUM(COALESCE(discount, 0)) as total_discount')
            ->selectRaw('SUM(price - COALESCE(discount, 0)) as total_billed')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->first();

        $grossBilled = (float)($billingStats->gross_billed ?? 0);
        $totalDiscountGiven = (float)($billingStats->total_discount ?? 0);
        $totalBilled = (float)($billingStats->total_billed ?? 0);
        $totalPeriodPaid = (float)($billingStats->total_paid ?? 0);
        $outstanding = max(0, $totalBilled - $totalPeriodPaid);

        $outstandingOrders = TestOrder::with(['patient', 'hospital', 'doctor'])
            ->select('order_number', 'patient_id', 'hospital_id', 'doctor_id')
            ->selectRaw('MAX(ordered_at) as ordered_at')
            ->selectRaw('SUM(price) as total_price')
            ->selectRaw('SUM(COALESCE(discount, 0)) as total_discount')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->where('lab_id', $labId)
            ->whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->groupBy('order_number', 'patient_id', 'hospital_id', 'doctor_id')
            ->havingRaw('SUM(price - COALESCE(discount, 0)) > SUM(amount_paid)')
            ->orderBy('ordered_at', 'desc')
            ->paginate(10, ['*'], 'outstanding_page')->withQueryString();

        $orderNumbers = $outstandingOrders->pluck('order_number');
        $batchTests = TestOrder::with('test')->whereIn('order_number', $orderNumbers)->get()->groupBy('order_number');
        
        $outstandingOrders->getCollection()->transform(function ($order) use ($batchTests) {
            $order->tests = $batchTests->get($order->order_number, collect([]))->map(fn($o) => [
                'test_name' => $o->test?->test_name ?? 'Test',
                'price' => (float)$o->price,
                'discount' => (float)($o->discount ?? 0),
                'net_price' => max(0, (float)$o->price - (float)($o->discount ?? 0)),
            ]);
            $gross = (float)($order->total_price ?? 0);
            $disc = (float)($order->total_discount ?? 0);
            $paid = (float)($order->total_paid ?? 0);
            $order->net_price = max(0, $gross - $disc);
            $order->balance = max(0, ($gross - $disc) - $paid);
            return $order;
        });

        // 4. Wallet Aggregations
        $walletDepositQuery = \App\Models\PatientWalletTransaction::where('lab_id', $labId)
            ->where(function ($q) {
                $q->whereIn('type', ['deposit', 'credit', 'topup'])
                  ->orWhere('amount', '>', 0);
            })
            ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        $totalWalletBalances = $walletDepositQuery->sum('amount');

        // If no deposit transactions exist for this period, check if there are any deposit transactions at all
        if ($totalWalletBalances == 0) {
            $hasAnyDepositTx = \App\Models\PatientWalletTransaction::where('lab_id', $labId)->exists();
            if (!$hasAnyDepositTx) {
                $totalWalletBalances = Patient::where('lab_id', $labId)->sum('wallet_balance');
            }
        }

        $totalWalletSpent = Payment::where('lab_id', $labId)
            ->where('payment_method', 'Wallet')
            ->whereNull('deleted_at')
            ->whereBetween('payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
            ->sum('amount_paid');

        return Inertia::render('Accounting/Index', [
            'incomeSources' => $incomeData,
            'expenses' => $expenses,
            'expensesByCategory' => $expensesByCategory,
            'outstandingOrders' => $outstandingOrders,
            'totalWalletBalances' => $totalWalletBalances,
            'totalWalletSpent' => $totalWalletSpent,
            'totalIncome' => $totalIncome,
            'totalExpenses' => $totalExpenses,
            'totalBilled' => $totalBilled,
            'grossBilled' => $grossBilled,
            'totalDiscountGiven' => $totalDiscountGiven,
            'periodPaid' => $billingStats->total_paid ?? 0,
            'outstanding' => $outstanding,
            'totalBalance' => $totalIncome - $totalExpenses,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'payment_status' => $paymentStatus,
                'expense_search' => $expenseSearch,
                'expense_start_date' => $expenseStartDate,
                'expense_end_date' => $expenseEndDate,
            ],
            'expenseCategories' => $allCategories,
            'doctors' => Doctor::where('lab_id', $labId)->where('is_active', true)->get(['id', 'name']),
            'hospitals' => Hospital::where('lab_id', $labId)->where('is_active', true)->get(['id', 'name']),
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
            ->whereHas('payments', function ($q) use ($startDate, $endDate) {
                $q->whereBetween('payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            })
            ->select('test_orders.*')
            ->with(['patient', 'test', 'hospital', 'doctor']);

        if ($paymentStatus === 'No Payment') {
            $query->where('test_orders.amount_paid', '=', 0);
        } elseif ($paymentStatus === 'Part Payment') {
            $query->where('test_orders.amount_paid', '>', 0)
                  ->whereRaw('test_orders.amount_paid < (test_orders.price - COALESCE(test_orders.discount, 0))');
        } elseif ($paymentStatus === 'Full Payment') {
            $query->whereRaw('test_orders.amount_paid >= (test_orders.price - COALESCE(test_orders.discount, 0))');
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
            ->with(['patient', 'test', 'hospital', 'doctor']);

        if ($request->boolean('fetch_all')) {
            if ($startDate && $endDate) {
                $query->whereBetween('test_orders.ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            }
        } else {
            $query->whereHas('payments', function ($q) use ($startDate, $endDate) {
                $q->whereBetween('payment_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
            });
        }

        if ($paymentStatus === 'No Payment') {
            $query->where('test_orders.amount_paid', '=', 0);
        } elseif ($paymentStatus === 'Part Payment') {
            $query->where('test_orders.amount_paid', '>', 0)
                  ->whereRaw('test_orders.amount_paid < (test_orders.price - COALESCE(test_orders.discount, 0))');
        } elseif ($paymentStatus === 'Full Payment') {
            $query->whereRaw('test_orders.amount_paid >= (test_orders.price - COALESCE(test_orders.discount, 0))');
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
            ->whereRaw('test_orders.price - COALESCE(test_orders.discount, 0) > test_orders.amount_paid');

        if (!empty($validated['start_date']) && !empty($validated['end_date'])) {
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

                $balance = (float)$order->price - (float)($order->discount ?? 0) - (float)$order->amount_paid;
                if ($balance <= 0) continue;

                $paymentForOrder = min($balance, $remainingAmount);
                $remainingAmount -= $paymentForOrder;

                $order->update([
                    'amount_paid' => $order->amount_paid + $paymentForOrder,
                    'payment_status' => ($order->amount_paid + $paymentForOrder) >= ($order->price - ($order->discount ?? 0)) ? 'paid' : 'partial',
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
            ->whereRaw('test_orders.price - COALESCE(test_orders.discount, 0) > test_orders.amount_paid');

        if (!empty($validated['start_date']) && !empty($validated['end_date'])) {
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

    public function updateExpense(Request $request, Expense $expense)
    {
        $this->authorize('expenses.manage');

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'category' => 'required|string|max:255',
            'description' => 'required|string|max:500',
            'entry_date' => 'required|date',
        ]);

        $expense->update($validated);

        return redirect()->back()->with('success', 'Expense updated successfully.');
    }

    public function renameExpenseCategory(Request $request)
    {
        $this->authorize('expenses.manage');

        $validated = $request->validate([
            'old_category' => 'required|string',
            'new_category' => 'required|string|max:255',
        ]);

        $expenses = Expense::where('lab_id', auth()->user()->lab_id)
            ->where('category', $validated['old_category'])
            ->get();
            
        foreach ($expenses as $expense) {
            $expense->update(['category' => $validated['new_category']]);
        }

        return redirect()->back()->with('success', "Category renamed from {$validated['old_category']} to {$validated['new_category']}.");
    }

    public function destroyExpense(Expense $expense)
    {
        $this->authorize('expenses.manage');

        $expense->delete();

        return redirect()->back()->with('success', 'Expense record deleted successfully.');
    }
}

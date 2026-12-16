<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\TestOrder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Requests\StorePaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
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
    public function storeBatch(Request $request)
    {
        $this->authorize('billing.manage');

        $validated = $request->validate([
            'order_number' => 'required|string|exists:test_orders,order_number',
            'amount_paid' => 'required|numeric|min:0.01',
            'payment_method' => 'required|string',
            'payment_date' => 'required|date',
            'notes' => 'nullable|string',
        ]);

        $orders = TestOrder::where('order_number', $validated['order_number'])
            ->where('payment_status', '!=', 'paid')
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            return redirect()->back()->with('error', 'This order is already fully paid.');
        }

        $remainingPayment = (float) $validated['amount_paid'];
        $paymentId = $this->generateUniquePaymentId();

        DB::transaction(function () use ($orders, $validated, &$remainingPayment, $paymentId) {
            foreach ($orders as $order) {
                if ($remainingPayment <= 0)
                    break;

                $effectivePrice = (float) $order->price - (float) ($order->discount ?? 0);
                $balance = max(0, $effectivePrice - (float) $order->amount_paid);

                if ($balance <= 0)
                    continue;

                $paymentForOrder = min($remainingPayment, $balance);
                $newPaid = (float) $order->amount_paid + $paymentForOrder;

                // Update order status logic
                $status = 'partial';
                if ($newPaid >= $effectivePrice - 0.001) {
                    $status = 'paid';
                }

                $order->update([
                    'amount_paid' => $newPaid,
                    'payment_status' => $status,
                ]);

                // Create Payment Record
                Payment::create([
                    'test_order_id' => $order->id,
                    'amount_paid' => $paymentForOrder,
                    'payment_method' => $validated['payment_method'],
                    'payment_date' => $validated['payment_date'],
                    'notes' => $validated['notes'] ?? ('Batch payment for ' . $validated['order_number']),
                    'payment_id' => $paymentId,
                    'processed_by' => auth()->id(),
                    'lab_id' => auth()->user()->lab_id,
                ]);

                $remainingPayment -= $paymentForOrder;
            }

            if ($remainingPayment > 0) {
                $patient = $orders->first()->patient;
                $patient->increment('wallet_balance', $remainingPayment);

                \App\Models\PatientWalletTransaction::create([
                    'patient_id' => $patient->id,
                    'amount' => $remainingPayment,
                    'type' => 'deposit',
                    'order_number' => $validated['order_number'],
                    'notes' => 'Excess payment from batch payment ' . $validated['order_number'],
                    'processed_by' => auth()->id(),
                    'lab_id' => auth()->user()->lab_id,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Batch payment recorded successfully.');
    }

    public function index(Request $request)
    {
        $this->authorize('billing.manage');

        $query = Payment::where('payments.lab_id', auth()->user()->lab_id)
            ->join('test_orders', 'payments.test_order_id', '=', 'test_orders.id')
            ->whereNull('test_orders.deleted_at')
            ->select(
                'payments.payment_id', 
                'payments.payment_date', 
                'payments.payment_method', 
                'payments.processed_by', 
                'test_orders.order_number'
            )
            ->selectRaw('MAX(payments.id) as id')
            ->selectRaw('MAX(payments.created_at) as created_at')
            ->selectRaw('SUM(payments.amount_paid) as amount_paid')
            ->groupBy(
                'payments.payment_id', 
                'payments.payment_date', 
                'payments.payment_method', 
                'payments.processed_by', 
                'test_orders.order_number'
            )
            ->with(['processedBy']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('payments.payment_id', 'like', "%{$search}%")
                  ->orWhere('test_orders.order_number', 'like', "%{$search}%")
                  ->orWhereHas('testOrder.patient', function ($q2) use ($search) {
                      $q2->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('payments.payment_date', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59']);
        }

        $payments = $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate(15)->withQueryString();

        $orderNumbers = $payments->pluck('order_number')->filter()->unique()->values();
        $batchTests = $orderNumbers->isNotEmpty()
            ? TestOrder::with(['patient', 'test'])
                ->where('lab_id', auth()->user()->lab_id)
                ->whereIn('order_number', $orderNumbers)
                ->get()
                ->groupBy('order_number')
            : collect([]);

        $payments->getCollection()->transform(function ($payment) use ($batchTests) {
            $batch = $batchTests->get($payment->order_number, collect([]));
            $payment->tests = $batch->map(fn($o) => [
                'id' => $o->test?->id,
                'test_name' => $o->test?->test_name ?? 'Test',
                'price' => (float) $o->price,
                'discount' => (float) ($o->discount ?? 0),
                'net_price' => max(0, (float) $o->price - (float) ($o->discount ?? 0)),
                'amount_paid' => (float) $o->amount_paid,
            ])->values();
            $totalPrice = (float) $batch->sum('price');
            $totalDiscount = (float) $batch->sum(fn($o) => (float) ($o->discount ?? 0));
            $totalBilled = max(0, $totalPrice - $totalDiscount);
            $totalPaid = (float) $batch->sum('amount_paid');

            $payment->order_total_price = $totalPrice;
            $payment->order_total_discount = $totalDiscount;
            $payment->order_total_billed = $totalBilled;
            $payment->order_total_paid = $totalPaid;
            $balance = max(0, round($totalBilled - $totalPaid, 2));
            $payment->order_balance = $balance;

            if ($balance <= 0.009 && $totalBilled > 0) {
                $payment->order_payment_status = 'paid';
            } elseif ($totalPaid > 0) {
                $payment->order_payment_status = 'partial';
            } else {
                $payment->order_payment_status = 'pending';
            }

            $payment->patient = $batch->first()?->patient;
            return $payment;
        });

        // Calculate Stats - respect date filters
        $statsQuery = Payment::where('lab_id', auth()->user()->lab_id);
        $orderStatsQuery = TestOrder::where('lab_id', auth()->user()->lab_id);

        if ($request->filled('search')) {
            $search = $request->search;
            $statsQuery->where(function($q) use ($search) {
                $q->where('payment_id', 'like', "%{$search}%")
                  ->orWhereHas('testOrder', function ($q2) use ($search) {
                      $q2->where('order_number', 'like', "%{$search}%")
                         ->orWhereHas('patient', function ($q3) use ($search) {
                             $q3->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%");
                         });
                  });
            });

            $orderStatsQuery->where(function($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhereHas('patient', function ($q2) use ($search) {
                      $q2->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $statsQuery->whereBetween('payment_date', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59']);
            $orderStatsQuery->whereBetween('ordered_at', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59']);
        }

        $stats = [
            'total_collected' => (clone $statsQuery)->sum('amount_paid'),
            'total_pending' => max(0, ((clone $orderStatsQuery)->sum(DB::raw('price - COALESCE(discount, 0)')) - (clone $orderStatsQuery)->sum('amount_paid'))),
            'completed_orders' => (clone $orderStatsQuery)->where('payment_status', 'paid')->count(),
            'partial_orders' => (clone $orderStatsQuery)->where('payment_status', 'partial')->count(),
        ];

        return Inertia::render('Payments/Index', [
            'payments' => $payments,
            'stats' => $stats,
            'filters' => $request->only(['search', 'start_date', 'end_date']),
        ]);
    }

    public function store(StorePaymentRequest $request)
    {
        $this->authorize('billing.manage');

        $validated = $request->validated();

        DB::transaction(function () use ($validated) {
            $order = TestOrder::findOrFail($validated['test_order_id']);
            $patient = $order->patient;

            $effectivePrice = (float) $order->price - (float) ($order->discount ?? 0);
            $balance = max(0, $effectivePrice - (float) $order->amount_paid);

            $paymentAmount = (float) $validated['amount_paid'];
            $paymentForOrder = min($paymentAmount, $balance);
            $excess = max(0, $paymentAmount - $balance);

            // Create Payment Record
            Payment::create([
                ...$validated,
                'amount_paid' => $paymentForOrder,
                'payment_id' => $this->generateUniquePaymentId(),
                'processed_by' => auth()->id(),
                'lab_id' => auth()->user()->lab_id,
            ]);

            // Update Order
            $newPaid = (float) $order->amount_paid + $paymentForOrder;
            $status = 'partial';

            if ($newPaid >= $effectivePrice - 0.001) {
                $status = 'paid';
            }

            $order->update([
                'amount_paid' => $newPaid,
                'payment_status' => $status,
            ]);

            if ($excess > 0) {
                $patient->increment('wallet_balance', $excess);

                \App\Models\PatientWalletTransaction::create([
                    'patient_id' => $patient->id,
                    'amount' => $excess,
                    'type' => 'deposit',
                    'order_number' => $order->order_number,
                    'notes' => 'Excess payment from single order payment ' . $order->order_number,
                    'processed_by' => auth()->id(),
                    'lab_id' => auth()->user()->lab_id,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Payment recorded successfully.');
    }

    public function destroy(Payment $payment)
    {
        $this->authorize('billing.manage');

        DB::transaction(function () use ($payment) {
            // Find all payments in the same batch/transaction group
            $paymentsInBatch = Payment::where('payment_id', $payment->payment_id)->get();

            foreach ($paymentsInBatch as $p) {
                $order = $p->testOrder;
                if ($order) {
                    // Revert Order Stats
                    $newPaid = max(0, (float)$order->amount_paid - (float)$p->amount_paid);
                    $status = 'pending';

                    if ($newPaid > 0) {
                        $status = 'partial';
                    }

                    $order->update([
                        'amount_paid' => $newPaid,
                        'payment_status' => $status,
                    ]);
                }
                $p->delete();
            }
        });

        return redirect()->back()->with('success', 'Payment batch deleted and orders updated.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use Illuminate\Http\Request;

class HospitalController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('referrals.manage');
        $hospitals = Hospital::query()
            ->when($request->search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return \Inertia\Inertia::render('Hospitals/Index', [
            'hospitals' => $hospitals,
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('referrals.manage');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
        ]);

        $hospital = Hospital::create($validated);

        if ($request->wantsJson()) {
            return response()->json($hospital);
        }

        return redirect()->back()->with('success', 'Hospital created successfully.');
    }

    public function update(Request $request, Hospital $hospital)
    {
        $this->authorize('referrals.manage');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
        ]);

        $hospital->update($validated);

        return redirect()->back()->with('success', 'Hospital updated successfully.');
    }

    public function destroy(Hospital $hospital)
    {
        $this->authorize('referrals.manage');

        $hospital->delete();

        return redirect()->back()->with('success', 'Hospital deleted successfully.');
    }

    public function account(Request $request, Hospital $hospital)
    {
        $this->authorize('referrals.manage');
        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());

        $query = \App\Models\TestOrder::where('hospital_id', $hospital->id)
            ->whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($request->filled('doctor_id')) {
            $query->where('doctor_id', $request->doctor_id);
        }

        $stats = $query->selectRaw('COUNT(DISTINCT order_number) as total_orders')
            ->selectRaw('SUM(price) as gross_billed')
            ->selectRaw('SUM(COALESCE(discount, 0)) as total_discount')
            ->selectRaw('SUM(price - COALESCE(discount, 0)) as total_billed')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->first();

        $stats->outstanding = max(0, ((float)($stats->total_billed ?? 0)) - (float)($stats->total_paid ?? 0));

        // Get detailed transactions (grouped by order)
        $txQuery = \App\Models\TestOrder::with(['patient', 'doctor'])
            ->where('hospital_id', $hospital->id)
            ->whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);

        if ($request->filled('doctor_id')) {
            $txQuery->where('doctor_id', $request->doctor_id);
        }

        $transactions = $txQuery->select('order_number', 'patient_id', 'doctor_id', 'ordered_at')
            ->selectRaw('SUM(price) as total_price')
            ->selectRaw('SUM(COALESCE(discount, 0)) as total_discount')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->groupBy('order_number', 'patient_id', 'doctor_id', 'ordered_at')
            ->latest('ordered_at')
            ->paginate(15)
            ->withQueryString();

        $orderNumbers = $transactions->pluck('order_number');
        $allTests = \App\Models\TestOrder::with('test')->whereIn('order_number', $orderNumbers)->get();

        $transactions->getCollection()->transform(function ($tx) use ($allTests) {
            $tx->tests = $allTests->where('order_number', $tx->order_number)->map(function ($t) {
                return [
                    'name' => $t->test->test_name ?? 'Unknown',
                    'price' => (float)$t->price,
                    'discount' => (float)($t->discount ?? 0),
                    'net_price' => max(0, (float)$t->price - (float)($t->discount ?? 0)),
                ];
            })->values();
            $gross = (float)($tx->total_price ?? 0);
            $disc = (float)($tx->total_discount ?? 0);
            $paid = (float)($tx->total_paid ?? 0);
            $tx->net_price = max(0, $gross - $disc);
            $tx->balance = max(0, ($gross - $disc) - $paid);
            return $tx;
        });

        return \Inertia\Inertia::render('Hospitals/Account', [
            'hospital' => $hospital,
            'stats' => $stats,
            'transactions' => $transactions,
            'doctors' => \App\Models\Doctor::where('hospital_id', $hospital->id)->get(),
            'filters' => $request->only(['start_date', 'end_date', 'doctor_id']),
        ]);
    }

    public function toggleReceiptBlock(Hospital $hospital)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403, 'Unauthorized action.');
        }

        $hospital->update([
            'receipt_blocked' => !$hospital->receipt_blocked
        ]);

        return redirect()->back()->with('success', 'Hospital result access ' . ($hospital->receipt_blocked ? 'blocked' : 'unblocked') . ' successfully.');
    }

    public function getDetails(Request $request, Hospital $hospital)
    {
        $this->authorize('referrals.manage');

        // Total Outstanding
        $statsQuery = \App\Models\TestOrder::where('hospital_id', $hospital->id);
        
        if ($request->filled('doctor_id')) {
            $statsQuery->where('doctor_id', $request->doctor_id);
        }
        if ($request->filled('start_date')) {
            $statsQuery->whereDate('ordered_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $statsQuery->whereDate('ordered_at', '<=', $request->end_date);
        }

        $stats = $statsQuery->selectRaw('SUM(price - COALESCE(discount, 0)) as total_billed')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->first();

        $outstanding = max(0, ($stats->total_billed ?? 0) - ($stats->total_paid ?? 0));

        // Doctors
        $doctors = $hospital->doctors()->select('id', 'name')->get();

        // Tests done under this hospital, ordered by date, grouped by order_number
        $query = \App\Models\TestOrder::with(['patient', 'test', 'doctor'])
            ->where('hospital_id', $hospital->id)
            ->orderBy('ordered_at', 'desc');
            
        if ($request->filled('doctor_id')) {
            $query->where('doctor_id', $request->doctor_id);
        }
        if ($request->filled('start_date')) {
            $query->whereDate('ordered_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('ordered_at', '<=', $request->end_date);
        }

        $allOrders = $query->get();
        
        // Group by order number to bundle subtests in the same invoice together
        $groupedOrders = [];
        foreach ($allOrders as $order) {
            $key = $order->order_number;
            if (!isset($groupedOrders[$key])) {
                $groupedOrders[$key] = [
                    'order_number' => $order->order_number,
                    'patient_name' => $order->patient ? ($order->patient->first_name . ' ' . $order->patient->last_name) : 'Unknown',
                    'doctor_name' => $order->doctor ? $order->doctor->name : 'No Doctor',
                    'doctor_id' => $order->doctor_id,
                    'ordered_at' => $order->ordered_at,
                    'total_price' => 0,
                    'total_discount' => 0,
                    'total_paid' => 0,
                    'tests' => [],
                ];
            }
            
            $groupedOrders[$key]['total_price'] += (float)$order->price;
            $groupedOrders[$key]['total_discount'] += (float)($order->discount ?? 0);
            $groupedOrders[$key]['total_paid'] += (float)$order->amount_paid;
            
            if ($order->test) {
                $groupedOrders[$key]['tests'][] = [
                    'name' => $order->test->test_name,
                    'price' => (float)$order->price,
                    'discount' => (float)($order->discount ?? 0),
                    'net_price' => max(0, (float)$order->price - (float)($order->discount ?? 0)),
                    'status' => $order->payment_status,
                ];
            }
        }

        return response()->json([
            'stats' => [
                'total_billed' => $stats->total_billed ?? 0,
                'total_paid' => $stats->total_paid ?? 0,
                'outstanding' => $outstanding
            ],
            'doctors' => $doctors,
            'transactions' => array_values($groupedOrders)
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Hmo;
use Illuminate\Http\Request;

class HmoController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('hmos.manage');
        $hmos = Hmo::query()
            ->when($request->search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return \Inertia\Inertia::render('Hmos/Index', [
            'hmos' => $hmos,
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('hmos.manage');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'nullable|string|max:255',
        ]);

        $hmo = Hmo::create($validated);

        if ($request->wantsJson()) {
            return response()->json($hmo);
        }

        return redirect()->back()->with('success', 'HMO created successfully.');
    }

    public function update(Request $request, Hmo $hmo)
    {
        $this->authorize('hmos.manage');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'nullable|string|max:255',
        ]);

        $hmo->update($validated);

        return redirect()->back()->with('success', 'HMO updated successfully.');
    }

    public function destroy(Hmo $hmo)
    {
        $this->authorize('hmos.manage');

        $hmo->delete();

        return redirect()->back()->with('success', 'HMO deleted successfully.');
    }

    public function getDetails(Request $request, Hmo $hmo)
    {
        $this->authorize('hmos.manage');

        // Total Outstanding
        $query = \App\Models\TestOrder::query()
            ->join('patients', 'test_orders.patient_id', '=', 'patients.id')
            ->where(function ($q) use ($hmo) {
                $q->where('test_orders.hmo_id', $hmo->id)
                  ->orWhere(function ($q2) use ($hmo) {
                      $q2->whereNull('test_orders.hmo_id')
                         ->where(function ($q3) {
                             $q3->where('test_orders.patient_type', 'hmo')
                                ->orWhereNull('test_orders.patient_type');
                         })
                         ->where('patients.hmo_id', $hmo->id);
                  });
            });

        if ($request->filled('start_date')) {
            $query->whereDate('test_orders.ordered_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('test_orders.ordered_at', '<=', $request->end_date);
        }

        $stats = (clone $query)->selectRaw('SUM(price - COALESCE(discount, 0)) as total_billed')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->first();

        $outstanding = max(0, ($stats->total_billed ?? 0) - ($stats->total_paid ?? 0));

        // Tests done under this HMO, ordered by date, grouped by order_number
        $allOrders = $query->with(['patient', 'test', 'doctor'])
            ->select('test_orders.*')
            ->orderBy('test_orders.ordered_at', 'desc')
            ->get();
        
        $groupedOrders = [];
        foreach ($allOrders as $order) {
            $key = $order->order_number;
            if (!isset($groupedOrders[$key])) {
                $groupedOrders[$key] = [
                    'order_number' => $order->order_number,
                    'patient_name' => $order->patient ? ($order->patient->first_name . ' ' . $order->patient->last_name) : 'Unknown',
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
            'transactions' => array_values($groupedOrders)
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\Test;
use App\Models\TestOrder;
use App\Models\TestResult;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        if (!$user->can('dashboard.view')) {
            if ($user->can('catalog.manage')) {
                return redirect()->route('tests.index');
            }
            if ($user->can('orders.view') || $user->can('orders.create')) {
                return redirect()->route('test-orders.index');
            }
            if ($user->can('results.enter') || $user->can('results.verify')) {
                return redirect()->route('test-results.index');
            }
            if ($user->can('patients.view') || $user->can('patients.create')) {
                return redirect()->route('patients.index');
            }
            if ($user->can('samples.collect')) {
                return redirect()->route('samples.index');
            }
            if ($user->can('billing.manage')) {
                return redirect()->route('payments.index');
            }
            if ($user->can('accounting.view')) {
                return redirect()->route('accounting.index');
            }
            if ($user->can('staff.manage')) {
                return redirect()->route('staff.index');
            }
            if ($user->can('referrals.manage')) {
                return redirect()->route('hospitals.index');
            }
            if ($user->can('hmos.manage')) {
                return redirect()->route('hmos.index');
            }
            if ($user->can('audit.view')) {
                return redirect()->route('audit-logs.index');
            }
            if ($user->can('lab.settings')) {
                return redirect()->route('lab.settings.edit');
            }
            abort(403, 'Unauthorized.');
        }

        $canViewStats = $user->is_super_admin
            || $user->can('accounting.view')
            || $user->can('accounting.view_sensitive');

        $startDate = $request->get('start_date', Carbon::today()->toDateString());
        $endDate = $request->get('end_date', Carbon::today()->toDateString());

        $now = Carbon::now();
        
        // Stats in range
        $rangeOrders = TestOrder::whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        $totalOrdersInRange = $rangeOrders->count();
        $totalRevenueInRange = $canViewStats ? $rangeOrders->sum('price') : 0;

        // Comparison (Previous Period of same duration)
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        $days = $start->diffInDays($end) + 1;
        
        $prevStart = $start->copy()->subDays($days);
        $prevEnd = $end->copy()->subDays($days);

        $prevRangeOrders = TestOrder::whereBetween('ordered_at', [$prevStart . ' 00:00:00', $prevEnd . ' 23:59:59']);
        $prevOrdersCount = $prevRangeOrders->count();
        $prevRevenueSum = $canViewStats ? $prevRangeOrders->sum('price') : 0;

        $revenueGrowth = $prevRevenueSum > 0
            ? (($totalRevenueInRange - $prevRevenueSum) / $prevRevenueSum) * 100
            : ($totalRevenueInRange > 0 ? 100 : 0);

        $ordersGrowth = $prevOrdersCount > 0
            ? (($totalOrdersInRange - $prevOrdersCount) / $prevOrdersCount) * 100
            : ($totalOrdersInRange > 0 ? 100 : 0);

        // Daily trends (Always last 7 days regardless of filter for visual consistency, or should it follow filter?)
        // Let's make it follow filter if range is <= 31 days, otherwise keep last 7 days?
        // User asked for "date range will handle that" for full details. 
        // Let's make trends follow range if range is small enough.
        
        $trends = [];
        $trendStart = $start;
        $trendEnd = $end;
        
        // If range is > 14 days, just show last 14 days in trend for readability
        if ($days > 14) {
            $trendStart = $end->copy()->subDays(13);
        }

        // Single indexed range query instead of 2x per-day whereDate() full table scans.
        $trendAggregates = TestOrder::query()
            ->whereBetween('ordered_at', [
                $trendStart->copy()->startOfDay()->toDateTimeString(),
                $trendEnd->copy()->endOfDay()->toDateTimeString(),
            ])
            ->selectRaw('DATE(ordered_at) as trend_day, COUNT(*) as order_count' . ($canViewStats ? ', SUM(price) as day_revenue' : ''))
            ->groupByRaw('DATE(ordered_at)')
            ->get()
            ->keyBy('trend_day');

        for ($date = $trendStart->copy(); $date->lte($trendEnd); $date->addDay()) {
            $dayKey = $date->toDateString();
            $row = $trendAggregates->get($dayKey);
            $trends[] = [
                'label' => $date->format('D'),
                'date' => $date->format('M d'),
                'revenue' => $canViewStats ? (float) ($row->day_revenue ?? 0) : 0,
                'orders' => (int) ($row->order_count ?? 0),
            ];
        }

        $stats = [
            'total_patients' => TestOrder::whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])->distinct('patient_id')->count('patient_id'),
            'total_tests' => Test::count(),
            'total_revenue' => $canViewStats ? TestOrder::sum('price') : 0,
            'current_day_revenue' => $totalRevenueInRange,
            'revenue_growth' => round($revenueGrowth, 1),
            'current_day_orders' => $totalOrdersInRange,
            'orders_growth' => round($ordersGrowth, 1),
            'pending_results' => TestOrder::where('status', 'pending')
                ->whereBetween('ordered_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
                ->count(),
            'recent_orders' => TestOrder::with(['patient'])
                ->whereNotNull('patient_id')
                ->latest('ordered_at')
                ->take(10)
                ->get()
                ->filter(fn ($o) => $o->patient !== null)
                ->take(5)
                ->values(),
            'trends' => $trends,
            'can_view_stats' => $canViewStats,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]
        ];

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'tests' => Test::where('is_active', true)
                ->with(['hmoPrices', 'hospitalPrices'])
                ->get(['id', 'test_name', 'test_code', 'price_walk_in', 'price_hmo', 'price_doctor_referred']),
            'hmos' => \App\Models\Hmo::where('is_active', true)->get(['id', 'name']),
            'hospitals' => \App\Models\Hospital::where('is_active', true)->get(['id', 'name']),
        ]);
    }

    public function getTestPatientCount(Request $request)
    {
        $this->authorize('dashboard.view');

        $request->validate([
            'test_id' => 'required|exists:tests,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $count = \App\Models\TestOrder::where('test_id', $request->test_id)
            ->whereBetween('ordered_at', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59'])
            ->distinct('patient_id')
            ->count('patient_id');

        return response()->json(['count' => $count]);
    }
}

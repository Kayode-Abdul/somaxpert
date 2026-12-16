<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    /**
     * Standalone expenses workspace for staff with expenses.manage
     * (including those without accounting.view / finance overview access).
     */
    public function index(Request $request): Response
    {
        $this->authorize('expenses.manage');

        $labId = auth()->user()->lab_id;
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $search = trim((string) $request->get('search', ''));

        if (empty($startDate) || !strtotime($startDate)) {
            $startDate = now()->startOfMonth()->toDateString();
        }
        if (empty($endDate) || !strtotime($endDate)) {
            $endDate = now()->toDateString();
        }
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $query = Expense::with('creator')
            ->where('lab_id', $labId)
            ->whereBetween('entry_date', [$startDate, $endDate]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('category', 'like', '%' . $search . '%')
                    ->orWhere('description', 'like', '%' . $search . '%')
                    ->orWhereHas('creator', function ($q2) use ($search) {
                        $q2->where('first_name', 'like', '%' . $search . '%')
                            ->orWhere('last_name', 'like', '%' . $search . '%');
                    });
            });
        }

        $expenses = $query->orderBy('entry_date', 'desc')
            ->paginate(15)
            ->withQueryString();

        $expensesByCategory = DB::table('expenses')
            ->where('lab_id', $labId)
            ->whereNull('deleted_at')
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->select('category', DB::raw('SUM(amount) as total_amount'))
            ->groupBy('category')
            ->orderByDesc('total_amount')
            ->get();

        $totalExpenses = (float) DB::table('expenses')
            ->where('lab_id', $labId)
            ->whereNull('deleted_at')
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->sum('amount');

        $expenseCategories = Expense::where('lab_id', $labId)
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values()
            ->all();

        return Inertia::render('Expenses/Index', [
            'expenses' => $expenses,
            'expensesByCategory' => $expensesByCategory,
            'expenseCategories' => $expenseCategories,
            'totalExpenses' => $totalExpenses,
            'filters' => [
                'search' => $search,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    public function store(Request $request)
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

    public function update(Request $request, Expense $expense)
    {
        $this->authorize('expenses.manage');

        if ((int) $expense->lab_id !== (int) auth()->user()->lab_id) {
            abort(403);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'category' => 'required|string|max:255',
            'description' => 'required|string|max:500',
            'entry_date' => 'required|date',
        ]);

        $expense->update($validated);

        return redirect()->back()->with('success', 'Expense updated successfully.');
    }

    public function renameCategory(Request $request)
    {
        $this->authorize('expenses.manage');

        $validated = $request->validate([
            'old_category' => 'required|string',
            'new_category' => 'required|string|max:255',
        ]);

        Expense::where('lab_id', auth()->user()->lab_id)
            ->where('category', $validated['old_category'])
            ->get()
            ->each(function (Expense $expense) use ($validated) {
                $expense->update(['category' => $validated['new_category']]);
            });

        return redirect()->back()->with(
            'success',
            "Category renamed from {$validated['old_category']} to {$validated['new_category']}."
        );
    }

    public function destroy(Expense $expense)
    {
        $this->authorize('expenses.manage');

        if ((int) $expense->lab_id !== (int) auth()->user()->lab_id) {
            abort(403);
        }

        $expense->delete();

        return redirect()->back()->with('success', 'Expense record deleted successfully.');
    }
}

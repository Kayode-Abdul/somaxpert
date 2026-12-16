<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePatientRequest;
use App\Http\Requests\UpdatePatientRequest;
use App\Models\Patient;
use App\Models\Hospital;
use App\Models\Doctor;
use App\Models\Hmo;
use App\Models\PatientClassification;

class PatientController extends Controller
{
    /**
     * Lightweight JSON search for order create/edit (desktop-safe at 70k+ patients).
     */
    public function search(\Illuminate\Http\Request $request)
    {
        $this->authorize('patients.view');

        $search = trim((string) $request->get('q', $request->get('search', '')));
        if (mb_strlen($search) < 2) {
            return response()->json(['data' => []]);
        }

        $searchTerms = preg_split('/\s+/', $search) ?: [];
        $labId = auth()->user()?->lab_id ? (int) auth()->user()->lab_id : null;
        $phoneHash = \App\Casts\LabEncrypted::blindIndex($search, $labId);

        $query = Patient::query()
            ->where('is_active', true)
            ->where(function ($q) use ($search, $searchTerms, $phoneHash) {
                $q->where('patient_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->when($phoneHash !== null, fn ($hq) => $hq->orWhere('phone_hash', $phoneHash))
                    ->orWhere(function ($nameQuery) use ($searchTerms) {
                        foreach ($searchTerms as $term) {
                            if ($term === '') {
                                continue;
                            }
                            $nameQuery->where(function ($wordQuery) use ($term) {
                                $wordQuery->where('first_name', 'like', "%{$term}%")
                                    ->orWhere('last_name', 'like', "%{$term}%");
                            });
                        }
                    });
            })
            ->orderBy('first_name')
            ->limit(20);

        return response()->json([
            'data' => $query->get([
                'id',
                'first_name',
                'last_name',
                'patient_id',
                'patient_type',
                'hmo_id',
                'hospital_id',
                'doctor_id',
                'sex',
                'phone',
                'wallet_balance',
            ]),
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(\Illuminate\Http\Request $request)
    {
        $this->authorize('patients.view');
        $query = Patient::query()->with(['hospital', 'doctor', 'hmo', 'classification']);

        if ($request->has('search')) {
            $search = trim((string) $request->get('search'));
            $searchTerms = preg_split('/\s+/', $search) ?: [];
            $labId = auth()->user()?->lab_id ? (int) auth()->user()->lab_id : null;
            $phoneHash = \App\Casts\LabEncrypted::blindIndex($search, $labId);

            $query->where(function ($q) use ($search, $searchTerms, $phoneHash) {
                // Match patient_id, encrypted phone blind-index, or legacy plaintext phone
                $q->where('patient_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->when($phoneHash !== null, fn ($hq) => $hq->orWhere('phone_hash', $phoneHash))
                    // Match each word against first_name or last_name
                    ->orWhere(function ($nameQuery) use ($searchTerms) {
                        foreach ($searchTerms as $term) {
                            $nameQuery->where(function ($wordQuery) use ($term) {
                                $wordQuery->where('first_name', 'like', "%{$term}%")
                                    ->orWhere('last_name', 'like', "%{$term}%");
                            });
                        }
                    });
            });
        }

        $patients = $query->latest()->paginate(10)->withQueryString();

        return \Inertia\Inertia::render('Patients/Index', [
            'patients' => $patients,
            'filters' => $request->only(['search']),
            'classifications' => PatientClassification::all(),
            'hospitals' => Hospital::all(),
            'doctors' => Doctor::all(),
            'hmos' => Hmo::all(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $this->authorize('patients.create');
        return \Inertia\Inertia::render('Patients/Create', [
            'hospitals' => Hospital::all(),
            'doctors' => Doctor::all(),
            'hmos' => Hmo::all(),
            'classifications' => PatientClassification::all(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePatientRequest $request)
    {
        $this->authorize('patients.create');
        $patient = Patient::create($request->validated());

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'patient' => $patient,
            ]);
        }

        return redirect()->route('patients.index')
            ->with('success', 'Patient created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Patient $patient)
    {
        $this->authorize('patients.view');
        $patient->load(['walletTransactions.processedByUser']);

        $isSqlite = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite';
        $statusAgg = $isSqlite
            ? 'group_concat(DISTINCT status)'
            : 'GROUP_CONCAT(DISTINCT status)';

        $orders = \App\Models\TestOrder::where('patient_id', $patient->id)
            ->select('order_number', 'patient_id')
            ->selectRaw('MAX(ordered_at) as ordered_at')
            ->selectRaw('SUM(price) as total_price')
            ->selectRaw('SUM(COALESCE(discount, 0)) as total_discount')
            ->selectRaw('SUM(amount_paid) as total_paid')
            ->selectRaw("{$statusAgg} as statuses")
            ->groupBy('order_number', 'patient_id')
            ->orderByDesc('ordered_at')
            ->paginate(15)
            ->withQueryString();

        $orderNumbers = $orders->getCollection()->pluck('order_number')->toArray();
        $testsByOrder = empty($orderNumbers)
            ? collect()
            : \App\Models\TestOrder::whereIn('order_number', $orderNumbers)
                ->with('test')
                ->get()
                ->groupBy('order_number');

        $orders->setCollection(
            $orders->getCollection()->map(function ($order) use ($testsByOrder) {
                $order->tests = isset($testsByOrder[$order->order_number])
                    ? $testsByOrder[$order->order_number]->pluck('test.test_name')->filter()->values()->toArray()
                    : [];

                $price = (float) $order->total_price;
                $discount = (float) ($order->total_discount ?? 0);
                $paid = (float) ($order->total_paid ?? 0);
                $order->balance = max(0, ($price - $discount) - $paid);

                $statusArray = array_filter(explode(',', (string) $order->statuses));
                if (in_array('pending', $statusArray, true)) {
                    $order->status = 'pending';
                } elseif (in_array('collected', $statusArray, true)) {
                    $order->status = 'collected';
                } elseif (in_array('processing', $statusArray, true)) {
                    $order->status = 'processing';
                } else {
                    $order->status = 'completed';
                }

                return $order;
            })
        );

        return \Inertia\Inertia::render('Patients/Show', [
            'patient' => $patient,
            'orders' => $orders,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Patient $patient)
    {
        $this->authorize('patients.edit');

        return \Inertia\Inertia::render('Patients/Edit', [
            'patient' => $patient,
            'hospitals' => Hospital::all(),
            'doctors' => Doctor::all(),
            'hmos' => Hmo::all(),
            'classifications' => PatientClassification::all(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePatientRequest $request, Patient $patient)
    {
        $this->authorize('patients.edit');

        $data = $request->validated();

        // Only persist fillable attributes; encrypted casts handle phone/email/etc.
        $patient->fill($data);
        $patient->save();

        return redirect()->route('patients.index')
            ->with('success', 'Patient updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Patient $patient)
    {
        $this->authorize('patients.delete');

        $patient->delete();

        return redirect()->route('patients.index')->with('success', 'Patient deleted successfully.');
    }
}

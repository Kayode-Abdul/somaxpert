<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAppointmentRequest;
use App\Http\Requests\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\DiagnosticResource;
use App\Models\Patient;
use App\Models\Test;
use App\Services\AppointmentCheckInService;
use App\Services\ResourceScheduleService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AppointmentController extends Controller
{
    public function index(Request $request, ResourceScheduleService $scheduler)
    {
        $this->authorize('orders.view');
        $query = Appointment::with(['patient', 'test', 'resource']);

        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->whereHas('patient', function ($pq) use ($search) {
                    $pq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('patient_id', 'like', "%{$search}%");
                })->orWhere('appointment_type', 'like', "%{$search}%")
                    ->orWhereHas('test', function ($tq) use ($search) {
                        $tq->where('test_name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('resource', function ($rq) use ($search) {
                        $rq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('date')) {
            $query->whereDate('scheduled_at', $request->date);
        }

        if ($request->filled('resource_id') && $request->resource_id !== 'all') {
            if ($request->resource_id === 'unassigned') {
                $query->whereNull('resource_id');
            } else {
                $query->where('resource_id', $request->resource_id);
            }
        }

        $appointments = $query->latest('scheduled_at')->paginate(15)->withQueryString();

        $boardDate = $request->get('date') ?: now()->toDateString();
        $resourceFilter = $request->filled('resource_id') && is_numeric($request->resource_id)
            ? (int) $request->resource_id
            : null;

        $board = $scheduler->dayBoard($boardDate, $resourceFilter);

        $resources = DiagnosticResource::query()
            ->where('is_active', true)
            ->when($resourceFilter, fn ($q) => $q->where('id', $resourceFilter))
            ->orderBy('name')
            ->get(['id', 'name', 'resource_type', 'modality', 'location']);

        // Always show a column per active resource (even if empty), plus unassigned if any.
        $boardPayload = $resources->map(function (DiagnosticResource $resource) use ($board) {
            $items = $board->get((string) $resource->id, collect());

            return [
                'key' => (string) $resource->id,
                'resource' => [
                    'id' => $resource->id,
                    'name' => $resource->name,
                    'resource_type' => $resource->resource_type,
                    'modality' => $resource->modality,
                    'location' => $resource->location,
                ],
                'appointments' => $items->values(),
            ];
        })->values();

        if (!$resourceFilter && $board->has('unassigned')) {
            $boardPayload->push([
                'key' => 'unassigned',
                'resource' => null,
                'appointments' => $board->get('unassigned')->values(),
            ]);
        }

        // When no resources exist yet, still surface unassigned bookings.
        if ($boardPayload->isEmpty() && $board->has('unassigned')) {
            $boardPayload->push([
                'key' => 'unassigned',
                'resource' => null,
                'appointments' => $board->get('unassigned')->values(),
            ]);
        }

        $resourcesForForm = DiagnosticResource::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'resource_type', 'modality', 'location']);

        return Inertia::render('Appointments/Index', [
            'appointments' => $appointments,
            'patients' => Patient::where('is_active', true)->get(['id', 'first_name', 'last_name', 'patient_id']),
            'tests' => Test::where('is_active', true)->get(['id', 'test_name', 'test_code', 'service_type', 'department']),
            'resources' => $resourcesForForm,
            'board' => $boardPayload,
            'board_date' => $boardDate,
            'filters' => $request->only(['search', 'status', 'date', 'resource_id']),
        ]);
    }

    public function store(StoreAppointmentRequest $request)
    {
        $this->authorize('orders.create');
        Appointment::create($request->validated());

        return redirect()->route('appointments.index')
            ->with('success', 'Appointment scheduled successfully.');
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment)
    {
        $this->authorize('orders.edit');
        $appointment->update($request->validated());

        return redirect()->route('appointments.index')
            ->with('success', 'Appointment updated successfully.');
    }

    public function checkIn(Appointment $appointment, AppointmentCheckInService $checkIn)
    {
        $this->authorize('orders.create');

        try {
            $result = $checkIn->checkIn($appointment);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $study = $result['study'];
        if ($study) {
            return redirect()
                ->route('diagnostic-studies.show', $study)
                ->with('success', 'Checked in. Order ' . $result['order']->order_number . ' created.');
        }

        return redirect()
            ->route('test-orders.show-batch', ['orderNumber' => str_replace('/', '-', $result['order']->order_number)])
            ->with('success', 'Checked in. Lab order ' . $result['order']->order_number . ' created.');
    }

    public function destroy(Appointment $appointment)
    {
        $this->authorize('orders.delete');
        $appointment->delete();

        return redirect()->route('appointments.index')
            ->with('success', 'Appointment cancelled and removed.');
    }
}
